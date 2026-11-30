<?php
// FDSK — майстер оновлення. Відкрийте https://ваш-сайт/upd після заміни файлів,
// увійшовши як адміністратор. Після завершення файл видаляє сам себе.
define('FDSK', true);
require __DIR__ . '/app/bootstrap.php';

$u = current_user();
$from = setting('app_version') ?: '2.0.0';
$to = FDSK_VERSION;

function upd_page(string $title, string $body): void {
    render_page_start($title, 'admin');
    page_header($title, 'refresh');
    echo $body;
    render_page_end();
    exit;
}

if (!$u || $u['role'] !== 'admin') {
    render_page_start(t('Оновлення FDSK'));
    echo '<div class="card narrow center-text"><div class="big-icon">' . icon('lock') . '</div><h1>' . h(t('Оновлення FDSK')) . '</h1>'
        . '<p class="sub">' . h(t('Увійдіть як адміністратор за своєю секретною адресою, а потім знову відкрийте цю сторінку.')) . '</p></div>';
    render_page_end();
    exit;
}

$versionOk = version_compare($to, $from, '>=');
$steps = [
    t('Перевірити сервер і базу даних'),
    t('Оновити структуру бази даних (дані не змінюються)'),
    t('Записати нову версію'),
    t('Видалити upd.php та install.php, якщо лишився'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $done = db_migrate();
    $last = json_decode(setting('last_migration') ?: '[]', true) ?: [];
    setting_set('app_version', $to);
    $removed = [];
    foreach (['install.php', 'upd.php'] as $f) {
        $p = __DIR__ . '/' . $f;
        if (is_file($p) && @unlink($p)) $removed[] = $f;
    }
    audit('update', "$from → $to" . ($done ? ' · ' . implode(', ', $done) : '') . ($removed ? ' · removed ' . implode(', ', $removed) : ''));
    $left = is_file(__FILE__);
    upd_page(t('Оновлення FDSK'), '<div class="card narrow-l">'
        . '<div class="flash flash-ok">' . icon('check') . '<span>' . h(t('FDSK оновлено до версії {0}.', $to)) . '</span></div>'
        . '<ul class="todo">'
        . '<li>' . h(t('Структура бази даних: {0}', ($done || !empty($last['steps'])) ? implode(', ', $done ?: $last['steps']) : t('без змін'))) . '</li>'
        . '<li>' . h(t('Версія: {0} → {1}', $from, $to)) . '</li>'
        . '<li>' . ($left ? '<b>' . h(t('Хостинг не дозволив видалити upd.php — видаліть його вручну.')) . '</b>' : h(t('Файл upd.php видалено.'))) . '</li>'
        . '</ul><p><a class="btn primary lg" href="' . h(url('admin')) . '">' . icon('grid') . h(t('До панелі')) . '</a></p></div>');
}

$changes = '';
foreach (fdsk_changelog() as $ver => $items) {
    if (version_compare($ver, $from, '>')) {
        $changes .= '<h3>' . h($ver) . '</h3><ul>' . implode('', array_map(fn($i) => '<li>' . h($i) . '</li>', $items)) . '</ul>';
    }
}
$checks = [
    ['PHP ' . PHP_VERSION, PHP_VERSION_ID >= 80000],
    ['pdo_sqlite', extension_loaded('pdo_sqlite')],
    ['sodium', extension_loaded('sodium')],
    ['openssl', extension_loaded('openssl')],
    [t('Запис у сховище'), is_writable(storage_path())],
];
$checkHtml = '';
$allOk = true;
foreach ($checks as [$n, $ok]) { $checkHtml .= '<span class="badge ' . ($ok ? 'st-active' : 'st-rejected') . '">' . ($ok ? '✓ ' : '✗ ') . h($n) . '</span> '; $allOk = $allOk && $ok; }

upd_page(t('Оновлення FDSK'), '<div class="card narrow-l">'
    . '<p class="sub">' . h(t('Встановлена версія')) . ': <b>' . h($from) . '</b> → ' . h(t('нова версія')) . ': <b>' . h($to) . '</b></p>'
    . (!$versionOk ? '<div class="flash flash-err">' . icon('alert') . '<span>' . h(t('Завантажені файли старіші за встановлену версію. Оновлення скасовано.')) . '</span></div>' : '')
    . ($changes !== '' ? '<h2>' . h(t('Що нового')) . '</h2>' . $changes : '<p class="sub">' . h(t('Ця версія вже встановлена — залишилось прибрати upd.php.')) . '</p>')
    . '<h2>' . h(t('Що буде зроблено')) . '</h2><ol class="todo">' . implode('', array_map(fn($s) => '<li>' . h($s) . '</li>', $steps)) . '</ol>'
    . '<p>' . $checkHtml . '</p>'
    . '<div class="hint">' . icon('info') . '<span>' . h(t('Перед оновленням бажано зробити копію каталогу сховища та файлу app/config.php. Файли, ключі та користувачі не змінюються.')) . '</span></div>'
    . (($versionOk && $allOk) ? '<form method="post">' . csrf_field() . '<button class="btn primary lg">' . icon('refresh') . h(t('Далі — оновити')) . '</button></form>' : '')
    . '</div>');
