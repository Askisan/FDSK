<?php
defined('FDSK') || exit;

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (cfg('trust_proxy_https') && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function is_localhost(): bool {
    $host = parse_url(base_url(), PHP_URL_HOST);
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function enforce_https(): void {
    if (!is_https() && !is_localhost()) {
        $u = parse_url(base_url());
        $origin = 'https://' . $u['host'] . (isset($u['port']) && $u['port'] != 80 ? ':' . $u['port'] : '');
        redirect($origin . ($_SERVER['REQUEST_URI'] ?? '/'));
    }
}

function send_security_headers(): void {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000');
    header_remove('X-Powered-By');
}

// ---------- журнал дій ----------

function audit(string $action, string $details = '', ?array $user = null): void {
    $user = $user ?? (function_exists('current_user') ? current_user() : null);
    q('INSERT INTO audit(ts, user_id, login, ip, action, details) VALUES(?,?,?,?,?,?)', [
        time(), $user['id'] ?? null, $user['login'] ?? null, client_ip(), $action, mb_substr($details, 0, 1000),
    ]);
}

// ---------- бани та обмеження частоти ----------

function check_ip_ban(): void {
    $ban = q1('SELECT * FROM bans WHERE ip = ? AND (expires_at IS NULL OR expires_at > ?) ORDER BY id DESC LIMIT 1', [client_ip(), time()]);
    if ($ban) {
        http_response_code(403);
        if (is_json_request()) json_out(['ok' => false, 'error' => t('Доступ заблоковано.')], 403);
        $msg = $ban['expires_at'] ? t('Доступ з вашої адреси заблоковано до {0}.', fmt_time((int)$ban['expires_at'])) : t('Доступ з вашої адреси заблоковано.');
        echo '<!doctype html><html lang="' . lang() . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>403</title><link rel="stylesheet" href="' . h(asset('app.css')) . '"><body class="guest"><main class="guest-main"><div class="card narrow center-text"><div class="big-icon">' . icon('ban') . '</div><h1>' . h($msg) . '</h1></div></main></body></html>';
        exit;
    }
}

function ban_ip(string $ip, ?int $minutes, string $reason): void {
    q('INSERT INTO bans(ip, reason, created_at, expires_at) VALUES(?,?,?,?)', [$ip, $reason, time(), $minutes ? time() + $minutes * 60 : null]);
    audit('ban', "$ip: $reason");
}

/** Рахує подію; повертає поточну кількість у вікні. */
function rate_hit(string $key, int $window): int {
    $now = time();
    $row = q1('SELECT count, window_start FROM rate WHERE key = ?', [$key]);
    if (!$row || $now - (int)$row['window_start'] > $window) {
        q('INSERT INTO rate(key, count, window_start) VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET count = 1, window_start = excluded.window_start', [$key, $now]);
        return 1;
    }
    q('UPDATE rate SET count = count + 1 WHERE key = ?', [$key]);
    return (int)$row['count'] + 1;
}

function rate_count(string $key, int $window): int {
    $row = q1('SELECT count, window_start FROM rate WHERE key = ?', [$key]);
    return ($row && time() - (int)$row['window_start'] <= $window) ? (int)$row['count'] : 0;
}

function rate_reset(string $key): void {
    q('DELETE FROM rate WHERE key = ?', [$key]);
}

/** Невдала спроба входу: після N спроб за 15 хв — тимчасовий бан IP. */
function login_failed(string $kind, string $detail): void {
    $ip = client_ip();
    $n = rate_hit("login:$ip", 900);
    audit('login_failed', "$kind: $detail (#$n)");
    if ($n >= max(3, setting_int('login_max_attempts'))) {
        rate_reset("login:$ip");
        ban_ip($ip, max(5, setting_int('ban_minutes')), t('Перевищено кількість спроб входу ({0})', $kind));
    }
}

// ---------- CSRF ----------

function csrf_token(): string {
    $s = current_session();
    return $s ? $s['csrf'] : '';
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void {
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len > 0 && empty($_POST) && empty($_FILES) && !is_json_request()) {
        http_response_code(413);
        error_page(413, t('Запит завеликий: перевищено обмеження хостингу (post_max_size / upload_max_filesize).'));
    }
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $tok = csrf_token();
    if ($tok === '' || !is_string($sent) || !hash_equals($tok, $sent)) {
        audit('csrf_fail', $_GET['r'] ?? '');
        if (is_json_request()) json_out(['ok' => false, 'error' => t('Сесія застаріла. Оновіть сторінку.')], 403);
        error_page(403, t('Недійсний токен безпеки. Оновіть сторінку.'));
    }
}

/** JSON-ендпоінти: вимагаємо власний заголовок (крос-сайтовий запит без CORS його не надішле). */
function require_xhr(): void {
    if (($_SERVER['HTTP_X_FDSK'] ?? '') !== '1' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['ok' => false, 'error' => 'Bad request'], 400);
    }
}

// ---------- обслуговування (замість cron) ----------

function maintenance_cleanup(bool $force = false): void {
    if (!$force && random_int(1, 50) !== 1) return;
    $now = time();
    q('DELETE FROM challenges WHERE expires_at < ?', [$now]);
    q('DELETE FROM bans WHERE expires_at IS NOT NULL AND expires_at < ?', [$now - 86400 * 30]);
    q('DELETE FROM rate WHERE window_start < ?', [$now - 86400 * 2]);
    q('DELETE FROM sessions WHERE revoked = 1 OR last_heartbeat < ? OR created_at < ?', [$now - 86400, $now - 86400 * 2]);
    // Випадкові реєстрації (відповідального не знайдено) та відхилені заявки видаляються автоматично
    $old = q("SELECT id FROM applications WHERE (is_random = 1 AND status = 'new' AND created_at < ?) OR (status = 'rejected' AND updated_at < ?)", [
        $now - 86400 * max(1, setting_int('random_ttl_days')),
        $now - 86400 * max(1, setting_int('rejected_ttl_days')),
    ])->fetchAll();
    foreach ($old as $a) {
        app_delete((int)$a['id']);
        audit('app_autodelete', '#' . $a['id'], ['id' => null, 'login' => 'system']);
    }
    q('DELETE FROM audit WHERE ts < ?', [$now - 86400 * 365]);
}
