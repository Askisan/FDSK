<?php
// FDSK v2 — майстер встановлення. Після встановлення блокується і має бути видалений.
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
    http_response_code(404);
    exit('FDSK вже встановлено. Видаліть install.php з сервера.');
}

require $appDir . '/lib/util.php';
require $appDir . '/lib/db.php';
require $appDir . '/lib/crypto.php';
require $appDir . '/lib/totp.php';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
session_name('fdsk_install');
session_set_cookie_params(['path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

// Ключ встановлення: лише власник хостингу може прочитати його через файловий менеджер / FTP.
// Це не дає сторонній людині «перехопити» встановлення, якщо вона відкриє install.php першою.
if (!is_file($keyFile)) {
    @file_put_contents($keyFile, random_code(3, 4) . "\n");
    @chmod($keyFile, 0600);
}
$installKey = is_file($keyFile) ? trim(file_get_contents($keyFile)) : '';

function i_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function detect_base_url(bool $https): string {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $host);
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
    $base = detect_base_url($https);
    $host = parse_url($base, PHP_URL_HOST);
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    return [
        ['PHP 8.0 або новіший', PHP_VERSION_ID >= 80000, 'Поточна версія: ' . PHP_VERSION, true],
        ['Розширення pdo_sqlite', extension_loaded('pdo_sqlite'), 'Потрібне для бази даних', true],
        ['Розширення sodium', extension_loaded('sodium'), 'Потрібне для шифрування', true],
        ['Розширення openssl', extension_loaded('openssl'), 'Потрібне для перевірки FIDO-ключів', true],
        ['Розширення mbstring', extension_loaded('mbstring'), 'Потрібне для роботи з текстом', true],
        ['HTTPS', $https || $local, $https ? 'Увімкнено' : ($local ? 'localhost — дозволено для тесту' : 'FIDO-ключі працюють лише через HTTPS. Увімкніть SSL на хостингу.'), true],
        ['Запис у каталог app/', is_writable(__DIR__ . '/app'), 'Потрібен для створення config.php', true],
        ['Розширення GD', extension_loaded('gd'), 'Бажано: видалення EXIF/геолокації з фото документів', false],
        ['Сховище поза public_html', !str_starts_with(default_storage(), __DIR__), default_storage(), false],
        ['upload_max_filesize', true, ini_get('upload_max_filesize') . ' (post_max_size ' . ini_get('post_max_size') . ')', false],
    ];
}

function page(string $title, string $body): void {
    echo '<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . i_h($title) . ' — встановлення FDSK</title><link rel="stylesheet" href="assets/app.css"></head><body class="guest"><main class="center">'
        . '<div class="card"><h1>🔐 Встановлення FDSK v2</h1>' . $body . '</div></main>'
        . '<script src="assets/qrcode.js"></script><script src="assets/install.js"></script></body></html>';
    exit;
}

$errors = [];
$step = $_POST['step'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($installKey === '' || !hash_equals($installKey, strtoupper(trim((string)($_POST['install_key'] ?? ($_SESSION['install_key'] ?? '')))))) {
        sleep(2);
        $errors[] = 'Невірний ключ встановлення.';
        $step = '';
    }
}

if (!$errors && $step === '1') {
    foreach (checks($https) as [$name, $ok, , $required]) if ($required && !$ok) $errors[] = "Не виконано вимогу: $name.";
    $d = [
        'site_name' => mb_substr(trim($_POST['site_name'] ?? 'FDSK'), 0, 60) ?: 'FDSK',
        'base_url' => rtrim(trim($_POST['base_url'] ?? ''), '/'),
        'storage' => rtrim(trim($_POST['storage'] ?? ''), '/'),
        'login' => trim($_POST['login'] ?? ''),
    ];
    $pass = (string)($_POST['password'] ?? '');
    $u = parse_url($d['base_url']);
    if (!$u || empty($u['host']) || !in_array($u['scheme'] ?? '', ['https', 'http'], true)) $errors[] = 'Неправильна адреса сайту.';
    if (($u['scheme'] ?? '') === 'http' && !in_array($u['host'] ?? '', ['localhost', '127.0.0.1'], true)) $errors[] = 'Адреса сайту має починатися з https://';
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $d['login'])) $errors[] = 'Логін адміністратора: 3–32 символи (латиниця, цифри, _ . -).';
    if (mb_strlen($pass) < 12) $errors[] = 'Пароль адміністратора — щонайменше 12 символів.';
    if ($pass !== ($_POST['password2'] ?? '')) $errors[] = 'Паролі не збігаються.';
    if ($d['storage'] === '' || !str_starts_with($d['storage'], '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $d['storage'])) $errors[] = 'Шлях до сховища має бути абсолютним.';
    if (!$errors) {
        if (!is_dir($d['storage']) && !@mkdir($d['storage'], 0700, true)) $errors[] = 'Не вдалося створити каталог сховища: ' . $d['storage'];
        elseif (!is_writable($d['storage'])) $errors[] = 'Немає права запису в каталог сховища.';
        elseif (glob($d['storage'] . '/fdsk.sqlite*')) $errors[] = 'У каталозі сховища вже є база FDSK. Оберіть порожній каталог.';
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
    if (!$d) { $errors[] = 'Сесію встановлення втрачено. Почніть спочатку.'; $step = ''; }
    elseif (totp_verify($d['totp'], (string)$_POST['code']) === null) { $errors[] = 'Код не підійшов. Перевірте час на телефоні та спробуйте ще раз.'; }
    else {
        // ---------- встановлення ----------
        $GLOBALS['FDSK_CFG'] = [
            'site_name' => $d['site_name'],
            'base_url' => $d['base_url'],
            'storage' => $d['storage'],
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
        $codes = recovery_codes_generate();
        $st = $pdo->prepare("INSERT INTO users(login, role, display_name, password_hash, totp_secret_enc, recovery_codes, status, webauthn_handle, created_at) VALUES(?, 'admin', 'Адміністратор', ?, ?, ?, 'active', ?, ?)");
        $st->execute([$d['login'], $d['password_hash'], enc_str($d['totp'], 'totp'), recovery_codes_hash($codes), b64u(random_bytes(32)), time()]);
        $pdo->prepare('INSERT INTO audit(ts, login, ip, action, details) VALUES(?,?,?,?,?)')->execute([time(), 'system', $_SERVER['REMOTE_ADDR'] ?? '', 'install', 'FDSK встановлено']);
        $cfg = "<?php\ndefined('FDSK') || exit;\n// Згенеровано install.php " . date('c') . ". НЕ публікуйте цей файл: тут ключ шифрування.\nreturn " . var_export($GLOBALS['FDSK_CFG'], true) . ";\n";
        $tmp = $cfgFile . '.tmp';
        file_put_contents($tmp, $cfg, LOCK_EX);
        @chmod($tmp, 0600);
        rename($tmp, $cfgFile);
        @unlink($keyFile);
        $adminUrl = $d['base_url'] . '/index.php?r=adm-' . $GLOBALS['FDSK_CFG']['admin_slug'];
        $selfDeleted = !empty($_POST['delete_self']) && @unlink(__FILE__);
        session_destroy();
        page('Готово', '<div class="flash flash-ok">✅ FDSK встановлено.</div>'
            . '<h3>1. Секретна адреса входу адміністратора</h3><p>Збережіть її. Інші адреси входу для адміністратора не працюють.</p><p class="code-big small">' . i_h($adminUrl) . '</p>'
            . '<h3>2. Резервні коди 2FA</h3><p>Кожен код можна використати один раз замість коду з телефону. Збережіть їх офлайн (папір, сейф) — вони більше не показуються.</p><pre class="codes">' . i_h(implode("\n", $codes)) . '</pre>'
            . '<h3>3. Що далі</h3><ol><li>' . ($selfDeleted ? 'Файл install.php видалено автоматично.' : '<b>Видаліть install.php з сервера.</b>') . '</li>'
            . '<li>Увійдіть за секретною адресою та вкажіть у налаштуваннях адресу Нової пошти для ключів.</li>'
            . '<li>Створіть модераторів (з їхніми телефонами) і зареєструйте їм FIDO-ключі.</li>'
            . '<li>Створіть папки та надайте до них доступ.</li></ol>'
            . '<p><a class="btn primary" href="' . i_h($adminUrl) . '">Перейти до входу →</a></p>');
    }
}

// ---------- сторінки майстра ----------

if ($step === '2') {
    $d = $_SESSION['install'];
    $uri = totp_uri($d['totp'], $d['login'], $d['site_name']);
    $html = ($errors ? '<div class="flash flash-err">' . implode('<br>', array_map('i_h', $errors)) . '</div>' : '')
        . '<h2>Крок 2 з 2: двофакторна автентифікація</h2>'
        . '<p>Відскануйте QR-код у додатку-автентифікаторі (Google Authenticator, Aegis, 2FAS, Microsoft Authenticator) і введіть 6-значний код. Код змінюється кожні 30 секунд.</p>'
        . '<div class="qr" data-qr="' . i_h($uri) . '"></div>'
        . '<p class="muted small">Або введіть ключ вручну: <span class="mono">' . i_h(trim(chunk_split($d['totp'], 4, ' '))) . '</span></p>'
        . '<form method="post"><input type="hidden" name="step" value="2">'
        . '<label>Код із додатку<input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" autofocus></label>'
        . '<label class="check"><input type="checkbox" name="delete_self" value="1" checked> Видалити install.php після встановлення</label>'
        . '<button class="btn primary wide">Завершити встановлення</button></form>';
    page('2FA', $html);
}

$rows = '';
foreach (checks($https) as [$name, $ok, $info, $required]) {
    $rows .= '<tr><td>' . ($ok ? '✅' : ($required ? '❌' : '⚠️')) . '</td><td>' . i_h($name) . '</td><td class="small muted">' . i_h($info) . '</td></tr>';
}
$v = fn($k, $def) => i_h($_POST[$k] ?? $def);
page('Крок 1', ($errors ? '<div class="flash flash-err">' . implode('<br>', array_map('i_h', $errors)) . '</div>' : '')
    . '<h2>Крок 1 з 2: перевірка та основні дані</h2>'
    . '<table class="tbl">' . $rows . '</table>'
    . '<div id="deny-check" class="flash flash-warn" hidden>⚠️ Каталог <b>app/</b> доступний з браузера — сервер не застосовує .htaccess. На nginx додайте правила з README, інакше встановлення небезпечне.</div>'
    . '<form method="post" class="stack"><input type="hidden" name="step" value="1">'
    . '<label>Ключ встановлення — відкрийте файл <b>app/install.key</b> через файловий менеджер хостингу або FTP<input type="text" name="install_key" required autocomplete="off" placeholder="XXXX-XXXX-XXXX"></label>'
    . '<label>Назва сайту<input type="text" name="site_name" value="' . $v('site_name', 'FDSK') . '" maxlength="60"></label>'
    . '<label>Адреса сайту (з https://)<input type="text" name="base_url" value="' . $v('base_url', detect_base_url($https)) . '" required></label>'
    . '<label>Каталог сховища (бажано поза public_html)<input type="text" name="storage" value="' . $v('storage', default_storage()) . '" required></label>'
    . '<label>Логін адміністратора<input type="text" name="login" value="' . $v('login', '') . '" required pattern="[a-zA-Z0-9_.\-]{3,32}" autocomplete="off"></label>'
    . '<label>Пароль адміністратора (від 12 символів)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>'
    . '<label>Повторіть пароль<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>'
    . '<button class="btn primary wide">Далі →</button></form>');
