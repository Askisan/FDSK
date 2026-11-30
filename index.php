<?php
// FDSK v2 — захищене файлове сховище. Єдина точка входу.
define('FDSK', true);
require __DIR__ . '/app/bootstrap.php';

$route = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';

$routes = [
    // публічні
    'login' => ['public', 'page_login'],
    'login_begin' => ['public', 'api_login_begin'],
    'login_finish' => ['public', 'api_login_finish'],
    'apply' => ['public', 'page_apply'],
    'status' => ['public', 'page_status'],
    'logout' => ['public', 'action_logout'],
    'heartbeat' => ['public', 'api_heartbeat'],
    'leave' => ['public', 'api_leave'],
    // користувачі
    'files' => ['files', 'page_files'],
    'download' => ['files', 'action_download'],
    // модератори та адміністратор
    'mod_apps' => ['mod', 'page_mod_apps'],
    'mod_users' => ['mod', 'page_mod_users'],
    'mod_user_action' => ['mod', 'action_mod_user'],
    'app' => ['mod', 'page_app'],
    'app_action' => ['mod', 'action_app'],
    'app_photo' => ['mod', 'action_app_photo'],
    // адміністратор
    'admin' => ['admin', 'page_admin'],
    'admin_apps' => ['admin', 'page_admin_apps'],
    'admin_users' => ['admin_users', 'page_admin_users'],
    'admin_user' => ['admin_users', 'page_admin_user'],
    'admin_user_new' => ['admin_users', 'page_admin_user_new'],
    'admin_user_action' => ['admin_users', 'action_admin_user'],
    'key_begin' => ['admin_users', 'api_key_begin'],
    'key_finish' => ['admin_users', 'api_key_finish'],
    'admin_folders' => ['admin_files', 'page_admin_folders'],
    'admin_folder' => ['admin_files', 'page_admin_folder'],
    'admin_folder_action' => ['admin_files', 'action_admin_folder'],
    'admin_online' => ['admin', 'page_admin_online'],
    'admin_audit' => ['admin', 'page_admin_audit'],
    'admin_bans' => ['admin', 'page_admin_bans'],
    'admin_announce' => ['admin', 'page_admin_announce'],
    'admin_settings' => ['admin', 'page_admin_settings'],
    'admin_security' => ['admin', 'page_admin_security'],
];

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
    http_response_code(404);
    exit('404');
}

[$file, $fn] = $routes[$route];
require __DIR__ . '/app/pages/' . $file . '.php';
$fn();
