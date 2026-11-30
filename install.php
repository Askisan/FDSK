<?php
// FDSK — майстер встановлення. Після встановлення блокується та видаляє сам себе.
define('FDSK', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$appDir = __DIR__ . '/app';
$cfgFile = $appDir . '/config.php';
$keyFile = $appDir . '/install.key';

if (is_file($cfgFile)) {
    // Сайт уже встановлено (наприклад, install.php потрапив на сервер разом з оновленням) — прибираємо себе
    @unlink(__FILE__);
    http_response_code(404);
    exit('FDSK is already installed — to update, open /upd. / FDSK вже встановлено — для оновлення відкрийте /upd.');
}

require $appDir . '/version.php';
require $appDir . '/lib/util.php';
require $appDir . '/lib/i18n.php';
require $appDir . '/lib/db.php';
require $appDir . '/lib/crypto.php';
require $appDir . '/lib/totp.php';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
if (in_array($_GET['lang'] ?? '', ['uk', 'en'], true)) {
    setcookie('fdsk_lang', $_GET['lang'], ['expires' => time() + 31536000, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE['fdsk_lang'] = $_GET['lang'];
}
session_name('fdsk_install');
session_set_cookie_params(['path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

// Ключ встановлення: прочитати його може лише власник хостингу (файловий менеджер / FTP).
if (!is_file($keyFile)) {
    @file_put_contents($keyFile, random_code(3, 4) . "\n");
    @chmod($keyFile, 0600);
}
$installKey = is_file($keyFile) ? trim(file_get_contents($keyFile)) : '';

function detect_base_url(bool $https): string {
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}

function default_storage(): string {
    $parent = dirname(__DIR__);
    $outside = $parent . '/fdsk_storage';
    if (is_dir($outside) ? is_writable($outside) : is_writable($parent)) return $outside;
    return __DIR__ . '/app/storage';
}

function checks(bool $https): array {
    $host = parse_url(detect_base_url($https), PHP_URL_HOST);
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    return [
        [t('PHP 8.0 або новіший'), PHP_VERSION_ID >= 80000, PHP_VERSION, true],
        ['pdo_sqlite', extension_loaded('pdo_sqlite'), t('база даних'), true],
        ['sodium', extension_loaded('sodium'), t('шифрування'), true],
        ['openssl', extension_loaded('openssl'), t('перевірка FIDO-ключів'), true],
        ['mbstring', extension_loaded('mbstring'), t('робота з текстом'), true],
        ['HTTPS', $https || $local, $https ? t('увімкнено') : ($local ? t('localhost — дозволено для тесту') : t('FIDO-ключі працюють лише через HTTPS. Увімкніть SSL на хостингу.')), true],
        [t('Запис у каталог app/'), is_writable(__DIR__ . '/app'), t('для створення config.php'), true],
        ['GD', extension_loaded('gd'), t('бажано: видалення EXIF/геолокації з фото документів'), false],
        [t('Сховище поза public_html'), !str_starts_with(default_storage(), __DIR__), default_storage(), false],
        ['upload_max_filesize', true, ini_get('upload_max_filesize') . ' / post_max_size ' . ini_get('post_max_size'), false],
    ];
}

function page(string $body): void {
    $lang = lang();
    $sw = '<div class="lang"><a href="?lang=uk"' . ($lang === 'uk' ? ' class="on"' : '') . '>УКР</a><a href="?lang=en"' . ($lang === 'en' ? ' class="on"' : '') . '>ENG</a></div>';
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . h(t('Встановлення FDSK')) . '</title><link rel="icon" href="assets/favicon.svg"><link rel="stylesheet" href="assets/app.css"></head><body class="guest">'
        . '<div class="guest-top"><span class="brand">FDSK</span>' . $sw . '</div><main class="guest-main"><div class="card wide-card">'
        . '<h1>' . h(t('Встановлення FDSK')) . '</h1>' . $body . '</div></main>'
        . '<script src="assets/qrcode.js"></script><script src="assets/install.js"></script></body></html>';
    exit;
}

function err_box(array $errors): string {
    return $errors ? '<div class="flash flash-err"><span>' . implode('<br>', array_map('h', $errors)) . '</span></div>' : '';
}

$errors = [];
$step = $_POST['step'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = strtoupper(trim((string)($_POST['install_key'] ?? ($_SESSION['install_key'] ?? ''))));
    if ($installKey === '' || !hash_equals($installKey, $sent)) {
        sleep(2);
        $errors[] = t('Невірний ключ встановлення.');
        $step = '';
    }
}

if (!$errors && $step === '1') {
    foreach (checks($https) as [$name, $ok, , $required]) if ($required && !$ok) $errors[] = t('Не виконано вимогу: {0}.', $name);
    $d = [
        'site_name' => mb_substr(trim($_POST['site_name'] ?? 'FDSK'), 0, 60) ?: 'FDSK',
        'base_url' => rtrim(trim($_POST['base_url'] ?? ''), '/'),
        'storage' => rtrim(trim($_POST['storage'] ?? ''), '/'),
        'login' => trim($_POST['login'] ?? ''),
        'pretty' => ($_POST['pretty'] ?? '') === '1',
    ];
    $pass = (string)($_POST['password'] ?? '');
    $u = parse_url($d['base_url']);
    if (!$u || empty($u['host']) || !in_array($u['scheme'] ?? '', ['https', 'http'], true)) $errors[] = t('Неправильна адреса сайту.');
    if (($u['scheme'] ?? '') === 'http' && !in_array($u['host'] ?? '', ['localhost', '127.0.0.1'], true)) $errors[] = t('Адреса сайту має починатися з https://');
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $d['login'])) $errors[] = t('Логін адміністратора: 3–32 символи (латиниця, цифри, _ . -).');
    if (mb_strlen($pass) < 12) $errors[] = t('Пароль адміністратора — щонайменше 12 символів.');
    if ($pass !== ($_POST['password2'] ?? '')) $errors[] = t('Паролі не збігаються.');
    if ($d['storage'] === '' || (!str_starts_with($d['storage'], '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $d['storage']))) $errors[] = t('Шлях до сховища має бути абсолютним.');
    if (!$errors) {
        if (!is_dir($d['storage']) && !@mkdir($d['storage'], 0700, true)) $errors[] = t('Не вдалося створити каталог сховища: {0}', $d['storage']);
        elseif (!is_writable($d['storage'])) $errors[] = t('Немає права запису в каталог сховища.');
        elseif (glob($d['storage'] . '/fdsk.sqlite*')) $errors[] = t('У каталозі сховища вже є база FDSK. Оберіть порожній каталог.');
    }
    if (!$errors) {
        $_SESSION['install_key'] = $installKey;
        $_SESSION['install'] = $d + ['password_hash' => password_hash($pass, PASSWORD_DEFAULT), 'totp' => totp_new_secret()];
        $step = '2';
    } else {
        $step = '';
    }
}

if (!$errors && $step === '2' && isset($_POST['code'])) {
    $d = $_SESSION['install'] ?? null;
    if (!$d) { $errors[] = t('Сесію встановлення втрачено. Почніть спочатку.'); $step = ''; }
    elseif (totp_verify($d['totp'], (string)$_POST['code']) === null) { $errors[] = t('Код не підійшов. Перевірте час на телефоні та спробуйте ще раз.'); }
    else {
        $GLOBALS['FDSK_CFG'] = [
            'site_name' => $d['site_name'],
            'base_url' => $d['base_url'],
            'storage' => $d['storage'],
            'pretty_urls' => $d['pretty'],
            'key' => base64_encode(random_bytes(32)),
            'admin_slug' => bin2hex(random_bytes(8)),
            'installed_at' => date('c'),
            'trust_proxy_header' => '',
            'trust_proxy_https' => false,
        ];
        foreach (['files', 'photos', 'logs'] as $sub) storage_path($sub);
        file_put_contents($d['storage'] . '/.htaccess', "Require all denied\nOptions -Indexes\n");
        file_put_contents($d['storage'] . '/index.html', '');
        $pdo = db();
        foreach (db_schema() as $sql) $pdo->exec($sql);
        $pdo->prepare('INSERT INTO settings(key, value) VALUES(?, ?)')->execute(['schema_version', (string)FDSK_SCHEMA]);
        $pdo->prepare('INSERT INTO settings(key, value) VALUES(?, ?)')->execute(['app_version', FDSK_VERSION]);
        $codes = recovery_codes_generate();
        $pdo->prepare("INSERT INTO users(login, role, display_name, password_hash, totp_secret_enc, recovery_codes, status, webauthn_handle, created_at) VALUES(?, 'admin', ?, ?, ?, ?, 'active', ?, ?)")
            ->execute([$d['login'], t('Адміністратор'), $d['password_hash'], enc_str($d['totp'], 'totp'), recovery_codes_hash($codes), b64u(random_bytes(32)), time()]);
        $pdo->prepare('INSERT INTO audit(ts, login, ip, action, details) VALUES(?,?,?,?,?)')->execute([time(), 'system', $_SERVER['REMOTE_ADDR'] ?? '', 'install', 'FDSK installed']);
        $cfg = "<?php\ndefined('FDSK') || exit;\n// Generated by install.php " . date('c') . ". DO NOT publish this file: it contains the encryption key.\nreturn " . var_export($GLOBALS['FDSK_CFG'], true) . ";\n";
        $tmp = $cfgFile . '.tmp';
        file_put_contents($tmp, $cfg, LOCK_EX);
        @chmod($tmp, 0600);
        rename($tmp, $cfgFile);
        @unlink($keyFile);
        $adminUrl = $d['base_url'] . ($d['pretty'] ? '/adm-' : '/index.php?r=adm-') . $GLOBALS['FDSK_CFG']['admin_slug'];
        @unlink(__DIR__ . '/upd.php'); // майстер оновлення новій установці не потрібен
        $selfDeleted = !empty($_POST['delete_self']) && @unlink(__FILE__);
        session_destroy();
        page('<div class="flash flash-ok"><span>' . h(t('FDSK встановлено.')) . '</span></div>'
            . '<h3>1. ' . h(t('Секретна адреса входу адміністратора')) . '</h3><p class="sub">' . h(t('Збережіть її. Інші адреси входу для адміністратора не працюють.')) . '</p><p class="code-big small" data-copy>' . h($adminUrl) . '</p>'
            . '<h3>2. ' . h(t('Резервні коди 2FA')) . '</h3><p class="sub">' . h(t('Кожен код можна використати один раз замість коду з телефону. Збережіть їх офлайн — вони більше не показуються.')) . '</p><pre class="codes">' . h(implode("\n", $codes)) . '</pre>'
            . '<h3>3. ' . h(t('Що далі')) . '</h3><ol class="todo"><li>' . ($selfDeleted ? h(t('Файл install.php видалено автоматично.')) : '<b>' . h(t('Видаліть install.php з сервера.')) . '</b>') . '</li>'
            . '<li>' . h(t('Увійдіть за секретною адресою та вкажіть у налаштуваннях адресу Нової пошти для ключів.')) . '</li>'
            . '<li>' . h(t('Створіть модераторів (з їхніми телефонами) і зареєструйте їм FIDO-ключі.')) . '</li>'
            . '<li>' . h(t('Створіть папки та надайте до них доступ.')) . '</li></ol>'
            . '<p><a class="btn primary lg" href="' . h($adminUrl) . '">' . h(t('Перейти до входу')) . ' →</a></p>');
    }
}

if ($step === '2') {
    $d = $_SESSION['install'];
    $uri = totp_uri($d['totp'], $d['login'], $d['site_name']);
    page(err_box($errors)
        . '<ol class="progress"><li class="done">' . h(t('Дані')) . '</li><li class="now">' . h(t('Двофакторна автентифікація')) . '</li><li>' . h(t('Готово')) . '</li></ol>'
        . '<p>' . h(t('Відскануйте QR-код у додатку-автентифікаторі (Google Authenticator, Aegis, 2FAS, Microsoft Authenticator) і введіть 6-значний код. Код змінюється кожні 30 секунд.')) . '</p>'
        . '<div class="qr" data-qr="' . h($uri) . '"></div>'
        . '<p class="sub">' . h(t('Або введіть ключ вручну:')) . ' <span class="mono">' . h(trim(chunk_split($d['totp'], 4, ' '))) . '</span></p>'
        . '<form method="post"><input type="hidden" name="step" value="2">'
        . '<label>' . h(t('Код із додатку')) . '<input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" autofocus class="otp"></label>'
        . '<label class="check"><input type="checkbox" name="delete_self" value="1" checked> ' . h(t('Видалити install.php після встановлення')) . '</label>'
        . '<button class="btn primary lg">' . h(t('Завершити встановлення')) . '</button></form>');
}

$rows = '';
foreach (checks($https) as [$name, $ok, $info, $required]) {
    $rows .= '<tr><td>' . ($ok ? '✅' : ($required ? '❌' : '⚠️')) . '</td><td>' . h($name) . '</td><td class="small muted">' . h($info) . '</td></tr>';
}
$v = fn($k, $def) => h(is_string($_POST[$k] ?? null) ? $_POST[$k] : $def);
page(err_box($errors)
    . '<ol class="progress"><li class="now">' . h(t('Дані')) . '</li><li>' . h(t('Двофакторна автентифікація')) . '</li><li>' . h(t('Готово')) . '</li></ol>'
    . '<h2>' . h(t('Перевірка сервера')) . '</h2><div class="table-wrap"><table class="tbl">' . $rows . '</table></div>'
    . '<div id="deny-check" class="flash flash-err" hidden><span>' . h(t('Каталог app/ доступний з браузера — сервер не застосовує .htaccess. На nginx додайте правила з README, інакше встановлення небезпечне.')) . '</span></div>'
    . '<div id="rewrite-check" class="flash flash-ok" hidden><span>' . h(t('mod_rewrite працює: адреси сторінок будуть без розширення (/login, /files).')) . '</span></div>'
    . '<form method="post"><input type="hidden" name="step" value="1"><input type="hidden" name="pretty" id="pretty" value="0">'
    . '<fieldset><legend>' . h(t('Ключ встановлення')) . '</legend><label>' . h(t('Відкрийте файл app/install.key через файловий менеджер хостингу або FTP і скопіюйте код')) . '<input type="text" name="install_key" required autocomplete="off" placeholder="XXXX-XXXX-XXXX" class="mono"></label></fieldset>'
    . '<fieldset><legend>' . h(t('Сайт')) . '</legend><div class="grid2">'
    . '<label>' . h(t('Назва сайту')) . '<input type="text" name="site_name" value="' . $v('site_name', 'FDSK') . '" maxlength="60"></label>'
    . '<label>' . h(t('Адреса сайту (з https://)')) . '<input type="text" name="base_url" value="' . $v('base_url', detect_base_url($https)) . '" required></label>'
    . '<label class="span2">' . h(t('Каталог сховища (бажано поза public_html)')) . '<input type="text" name="storage" value="' . $v('storage', default_storage()) . '" required class="mono"></label></div></fieldset>'
    . '<fieldset><legend>' . h(t('Адміністратор')) . '</legend><div class="grid2">'
    . '<label class="span2">' . h(t('Логін адміністратора')) . '<input type="text" name="login" value="' . $v('login', '') . '" required pattern="[a-zA-Z0-9_.\-]{3,32}" autocomplete="off"></label>'
    . '<label>' . h(t('Пароль (від 12 символів)')) . '<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>'
    . '<label>' . h(t('Повторіть пароль')) . '<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label></div></fieldset>'
    . '<button class="btn primary lg">' . h(t('Далі')) . ' →</button></form>');
