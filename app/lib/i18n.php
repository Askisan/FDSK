<?php
defined('FDSK') || exit;

// Двомовний інтерфейс: українська (основна) та англійська.
// Ключ перекладу — український текст; англійський словник — app/lang/en.php.

function lang(): string {
    static $lang = null;
    if ($lang === null) {
        $c = $_COOKIE['fdsk_lang'] ?? '';
        if ($c === 'uk' || $c === 'en') {
            $lang = $c;
        } else {
            $al = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
            $lang = (str_starts_with($al, 'en') ? 'en' : 'uk');
        }
    }
    return $lang;
}

/** Переклад: t('Файл «{0}» завантажено', $name) */
function t(string $uk, ...$args): string {
    static $dict = null;
    $s = $uk;
    if (lang() === 'en') {
        if ($dict === null) $dict = require dirname(__DIR__) . '/lang/en.php';
        $s = $dict[$uk] ?? $uk;
    }
    foreach ($args as $i => $a) $s = str_replace('{' . $i . '}', (string)$a, $s);
    return $s;
}

/** Рядки для JavaScript (передаються через data-атрибут, бо CSP забороняє inline-скрипти). */
function js_strings(): array {
    return [
        'tap' => t('Вставте ключ і торкніться його…'),
        'verifying' => t('Перевірка…'),
        'noWebauthn' => t('Ваш браузер не підтримує FIDO2/WebAuthn.'),
        'cancelled' => t('Операцію скасовано або час вийшов. Спробуйте ще раз і торкніться ключа.'),
        'already' => t('Цей ключ уже зареєстровано.'),
        'https' => t('Потрібне HTTPS-з’єднання і правильна адреса сайту.'),
        'unknown' => t('Невідома помилка.'),
        'tapUser' => t('Вставте ключ користувача і торкніться його…'),
        'idleSoon' => t('Через {0} с сесію буде призупинено через бездіяльність. Рухніть мишею або натисніть клавішу.'),
        'serverError' => t('Помилка сервера'),
        'copied' => t('Скопійовано'),
    ];
}
