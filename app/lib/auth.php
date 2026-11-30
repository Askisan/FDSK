<?php
defined('FDSK') || exit;

// Власні серверні сесії: у cookie лише випадковий токен, у БД — його sha256.
// Сесія завершується, якщо:
//   * користувач вийшов / адміністратор примусово завершив її (revoked);
//   * вкладку закрито — перестали надходити heartbeat-запити (heartbeat_grace_s);
//   * користувач пішов із сайту (beacon "leave") і не повернувся за leave_grace_s;
//   * немає активності довше session_idle_min або сесія старша за session_absolute_h;
//   * змінився браузер (User-Agent).

function session_cookie_name(): string {
    return is_https() ? '__Host-fdsk_sid' : 'fdsk_sid';
}

function cookie_opts(int $expires = 0): array {
    return ['expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict'];
}

/**
 * Стан серверної сесії:
 *   active     — звичайна робота;
 *   idle       — користувач бездіяв session_idle_min хвилин: інтерфейс закрито, але завантаження,
 *                що вже йдуть, тривають ще reauth_window_min хвилин — за цей час треба знову увійти з ключем;
 *   superseded — після бездіяльності користувач увійшов знову (нова сесія успадковує завантаження);
 *   ended      — вихід, примусове завершення, сторінку закрито / пішов із сайту, сплив час.
 */
function session_state(array $s, ?int $heartbeatGrace = null): string {
    $now = time();
    if ((int)$s['revoked'] === 1) return 'ended';
    if (!empty($s['superseded_by'])) return 'superseded';
    $hb = $heartbeatGrace ?? max(30, setting_int('heartbeat_grace_s'));
    if ($now - (int)$s['last_heartbeat'] > $hb) return 'ended';
    if ($now - (int)$s['created_at'] > 3600 * max(1, setting_int('session_absolute_h'))) return 'ended';
    if (setting('logout_on_leave') === '1' && (int)$s['left_at'] > 0
        && (int)$s['left_at'] >= (int)$s['last_heartbeat']
        && $now - (int)$s['left_at'] > max(3, setting_int('leave_grace_s'))) return 'ended';
    $idleAt = (int)$s['last_activity'] + 60 * max(1, setting_int('session_idle_min'));
    if ($now > $idleAt) {
        return $now > $idleAt + 60 * max(1, setting_int('reauth_window_min')) ? 'ended' : 'idle';
    }
    return 'active';
}

/** Скільки секунд лишилось, щоб повторно увійти після бездіяльності. */
function session_reauth_left(array $s): int {
    $idleAt = (int)$s['last_activity'] + 60 * max(1, setting_int('session_idle_min'));
    return max(0, $idleAt + 60 * max(1, setting_int('reauth_window_min')) - time());
}

function session_row_valid(array $s, ?int $heartbeatGrace = null): bool {
    return session_state($s, $heartbeatGrace) === 'active';
}

/** Сесія з cookie без перевірки стану (для heartbeat у стані idle та повторного входу). */
function raw_session(): ?array {
    $tok = $_COOKIE[session_cookie_name()] ?? '';
    if (!is_string($tok) || strlen($tok) < 40 || strlen($tok) > 64) return null;
    $s = q1('SELECT * FROM sessions WHERE id = ?', [hash('sha256', $tok)]);
    if (!$s || !hash_equals($s['ua'], hash('sha256', user_agent()))) return null;
    return $s;
}

/** Сесія у стані idle (бездіяльність, чекаємо повторного входу) або null. */
function idle_session(): ?array {
    $s = raw_session();
    return ($s && session_state($s) === 'idle') ? $s : null;
}

function current_session(): ?array {
    if (array_key_exists('FDSK_SESSION', $GLOBALS)) return $GLOBALS['FDSK_SESSION'];
    $GLOBALS['FDSK_SESSION'] = null;
    $GLOBALS['FDSK_USER'] = null;
    $s = raw_session();
    if (!$s) return null;
    $state = session_state($s);
    if ($state === 'idle') return null; // не завершуємо: завантаження ще можуть тривати
    $u = $state === 'active' ? q1('SELECT * FROM users WHERE id = ?', [$s['user_id']]) : null;
    if ($u && !user_can_login($u)) $u = null;
    if (!$u) {
        if ($state !== 'superseded') q('UPDATE sessions SET revoked = 1 WHERE id = ?', [$s['id']]);
        setcookie(session_cookie_name(), '', cookie_opts(time() - 3600));
        return null;
    }
    $GLOBALS['FDSK_SESSION'] = $s;
    $GLOBALS['FDSK_USER'] = $u;
    return $s;
}

function current_user(): ?array {
    current_session();
    return $GLOBALS['FDSK_USER'] ?? null;
}

/**
 * Чи можна продовжувати завантаження, розпочате в сесії $sid.
 * Слідуємо ланцюжку повторних входів (superseded_by) до актуальної сесії.
 */
function download_allowed(string $sid, int $grace): bool {
    for ($i = 0; $i < 10; $i++) {
        $s = q1('SELECT * FROM sessions WHERE id = ?', [$sid]);
        if (!$s) return false;
        $state = session_state($s, $grace);
        if ($state === 'superseded') { $sid = $s['superseded_by']; continue; }
        if ($state !== 'active' && $state !== 'idle') return false;
        $u = q1('SELECT * FROM users WHERE id = ?', [$s['user_id']]);
        return $u && user_can_login($u);
    }
    return false;
}

/** Відмітка про присутність: кожен запит сторінки або heartbeat. */
function session_touch(bool $activity): void {
    $s = current_session();
    if (!$s) return;
    $now = time();
    if ($activity) {
        q('UPDATE sessions SET last_heartbeat = ?, last_activity = ?, left_at = 0, ip = ? WHERE id = ?', [$now, $now, client_ip(), $s['id']]);
    } else {
        q('UPDATE sessions SET last_heartbeat = ?, left_at = 0 WHERE id = ?', [$now, $s['id']]);
    }
}

function user_can_login(array $u): bool {
    if ($u['status'] !== 'active') return false;
    if ($u['access_until'] && (int)$u['access_until'] < time()) return false;
    return true;
}

function session_create(array $user): void {
    $prev = raw_session();
    $tok = b64u(random_bytes(32));
    $now = time();
    q('INSERT INTO sessions(id, user_id, csrf, ip, ua, created_at, last_activity, last_heartbeat) VALUES(?,?,?,?,?,?,?,?)', [
        hash('sha256', $tok), $user['id'], b64u(random_bytes(32)), client_ip(), hash('sha256', user_agent()), $now, $now, $now,
    ]);
    q('UPDATE users SET last_login_at = ?, failed_logins = 0 WHERE id = ?', [$now, $user['id']]);
    if ($prev && (int)$prev['user_id'] === (int)$user['id'] && session_state($prev) === 'idle') {
        // Повторний вхід після бездіяльності: завантаження старої сесії продовжуються
        q('UPDATE sessions SET superseded_by = ? WHERE id = ?', [hash('sha256', $tok), $prev['id']]);
        audit('reauth', t('Повторний вхід після бездіяльності'), $user);
    } elseif ($prev) {
        q('UPDATE sessions SET revoked = 1 WHERE id = ?', [$prev['id']]);
    }
    setcookie(session_cookie_name(), $tok, cookie_opts());
    rate_reset('login:' . client_ip());
    unset($GLOBALS['FDSK_SESSION'], $GLOBALS['FDSK_USER']);
    audit('login', $user['role'], $user);
}

function session_destroy_current(): void {
    $s = current_session() ?? raw_session();
    if ($s) {
        q('UPDATE sessions SET revoked = 1 WHERE id = ?', [$s['id']]);
        audit('logout', '', q1('SELECT * FROM users WHERE id = ?', [$s['user_id']]));
    }
    setcookie(session_cookie_name(), '', cookie_opts(time() - 3600));
    $GLOBALS['FDSK_SESSION'] = null;
    $GLOBALS['FDSK_USER'] = null;
}

function sessions_revoke_user(int $userId): void {
    q('UPDATE sessions SET revoked = 1 WHERE user_id = ?', [$userId]);
}

function require_login(array $roles = ['admin', 'moderator', 'user']): array {
    $u = current_user();
    if (!$u) {
        $idle = idle_session() !== null;
        if (is_json_request()) json_out(['ok' => false, 'error' => $idle ? 'idle' : 'auth', 'login' => url('login')], 401);
        redirect(url('login', $idle ? ['reauth' => 1] : []));
    }
    if (!in_array($u['role'], $roles, true)) {
        audit('forbidden', $_GET['r'] ?? '');
        http_response_code(403);
        error_page(403, t('Доступ заборонено.'));
    }
    return $u;
}

function is_admin(): bool {
    return (current_user()['role'] ?? '') === 'admin';
}

function session_set_flash(array $f): void {
    $s = current_session();
    if (!$s) return;
    $list = json_decode($s['flash'] ?? '', true) ?: [];
    $list[] = $f;
    q('UPDATE sessions SET flash = ? WHERE id = ?', [json_encode($list, JSON_UNESCAPED_UNICODE), $s['id']]);
    $GLOBALS['FDSK_SESSION']['flash'] = json_encode($list, JSON_UNESCAPED_UNICODE);
}

function session_take_flash(): array {
    $s = current_session();
    if (!$s || empty($s['flash'])) return [];
    q('UPDATE sessions SET flash = NULL WHERE id = ?', [$s['id']]);
    $GLOBALS['FDSK_SESSION']['flash'] = null;
    return json_decode($s['flash'], true) ?: [];
}

// ---------- одноразові виклики (challenge) для WebAuthn до входу ----------

function challenge_create(string $purpose, ?int $userId, string $challenge, array $meta = [], int $ttl = 300): void {
    $tok = b64u(random_bytes(32));
    q('INSERT INTO challenges(id, purpose, user_id, challenge, meta, expires_at) VALUES(?,?,?,?,?,?)', [
        hash('sha256', $tok), $purpose, $userId, b64u($challenge), json_encode($meta), time() + $ttl,
    ]);
    setcookie('fdsk_ch_' . $purpose, $tok, cookie_opts(time() + $ttl));
}

/** Забирає (і видаляє) виклик — кожен можна використати лише один раз. */
function challenge_take(string $purpose): ?array {
    $tok = $_COOKIE['fdsk_ch_' . $purpose] ?? '';
    if (!is_string($tok) || $tok === '') return null;
    $id = hash('sha256', $tok);
    $c = q1('SELECT * FROM challenges WHERE id = ? AND purpose = ?', [$id, $purpose]);
    q('DELETE FROM challenges WHERE id = ?', [$id]);
    setcookie('fdsk_ch_' . $purpose, '', cookie_opts(time() - 3600));
    if (!$c || (int)$c['expires_at'] < time()) return null;
    $c['challenge_bin'] = b64u_dec($c['challenge']);
    $c['meta'] = json_decode($c['meta'] ?? '', true) ?: [];
    return $c;
}
