<?php
defined('FDSK') || exit;

require_once __DIR__ . '/version.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zlib.output_compression', '0');
date_default_timezone_set('Europe/Kyiv');

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) {
    header('Location: install.php');
    exit;
}
$GLOBALS['FDSK_CFG'] = require $cfgFile;

require_once __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/i18n.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/crypto.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/totp.php';
require_once __DIR__ . '/lib/webauthn.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/view.php';
require_once __DIR__ . '/lib/apps.php';
require_once __DIR__ . '/lib/groups.php';

ini_set('error_log', storage_path('logs') . '/php_errors.log');

set_exception_handler(function (Throwable $e) {
    error_log('[FDSK] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    if (is_json_request()) {
        json_out(['ok' => false, 'error' => t('Внутрішня помилка сервера.')], 500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><p>' . h(t('Внутрішня помилка сервера. Спробуйте пізніше.')) . '</p>';
    exit;
});

send_security_headers();
// Схема оновлюється автоматично, щоб сайт працював одразу після заміни файлів;
// upd.php показує адміністратору, що змінилось, і фіксує версію.
if ((int)setting('schema_version') < FDSK_SCHEMA) db_migrate();
enforce_https();
check_ip_ban();
maintenance_cleanup();
