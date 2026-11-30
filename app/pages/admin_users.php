<?php
defined('FDSK') || exit;

require_once __DIR__ . '/admin.php';

function moderator_options(): array {
    return [0 => '— без модератора —'] + array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id');
}

function page_admin_users(): void {
    admin_guard();
    $role = gets('role');
    $sql = 'SELECT u.*, m.login AS mod_login, (SELECT COUNT(*) FROM credentials c WHERE c.user_id = u.id) AS keys
            FROM users u LEFT JOIN users m ON m.id = u.moderator_id'
        . (in_array($role, ['admin', 'moderator', 'user'], true) ? ' WHERE u.role = ' . db()->quote($role) : '') . ' ORDER BY u.role, u.login';
    $users = q($sql)->fetchAll();
    render_page_start('Користувачі', 'admin_users');
    ?>
    <div class="card"><h1>👥 Користувачі та модератори</h1>
        <div class="tabs">
            <?php foreach (['' => 'Усі', 'user' => 'Користувачі', 'moderator' => 'Модератори', 'admin' => 'Адміністратор'] as $k => $l): ?>
                <a href="<?= h(url('admin_users', $k ? ['role' => $k] : [])) ?>" class="<?= $k === $role ? 'active' : '' ?>"><?= h($l) ?></a>
            <?php endforeach; ?>
        </div>
        <p><a class="btn primary" href="<?= h(url('admin_user_new')) ?>">➕ Створити користувача / модератора</a></p>
        <table class="tbl"><thead><tr><th>Логін</th><th>Ім’я</th><th>Роль</th><th>Модератор</th><th>Статус</th><th>Ключів</th><th>Доступ до</th><th>Останній вхід</th><th></th></tr></thead><tbody>
        <?php foreach ($users as $usr): ?>
            <tr class="<?= $usr['status'] !== 'active' ? 'row-warn' : '' ?>">
                <td><?= h($usr['login']) ?></td><td><?= h($usr['display_name']) ?></td><td><?= h(role_label($usr['role'])) ?></td>
                <td><?= h($usr['mod_login'] ?? '—') ?></td><td><?= h(status_label($usr['status'])) ?></td>
                <td><?= $usr['role'] === 'admin' ? 'TOTP' : (int)$usr['keys'] ?></td>
                <td><?= h(fmt_time($usr['access_until'] ? (int)$usr['access_until'] : null)) ?></td>
                <td><?= h(fmt_time($usr['last_login_at'] ? (int)$usr['last_login_at'] : null)) ?></td>
                <td><?php if ($usr['role'] !== 'admin'): ?><a class="btn small" href="<?= h(url('admin_user', ['id' => $usr['id']])) ?>">Керувати</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <?php
    render_page_end();
}

function validate_user_input(?int $selfId): array {
    $errors = [];
    $login = post('login');
    $role = post('role') === 'moderator' ? 'moderator' : 'user';
    $phoneRaw = post('phone');
    $phone = $phoneRaw !== '' ? normalize_phone($phoneRaw) : null;
    if ($selfId === null && !preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $login)) $errors[] = 'Логін: 3–32 символи (латиниця, цифри, _ . -).';
    if ($selfId === null && $login !== '' && qv('SELECT COUNT(*) FROM users WHERE login = ?', [$login])) $errors[] = 'Такий логін уже існує.';
    if ($phoneRaw !== '' && !$phone) $errors[] = 'Неправильний телефон.';
    if ($role === 'moderator' && !$phone) $errors[] = 'Для модератора потрібен телефон — за ним заявки автоматично прив’язуються до його команди.';
    if ($role === 'moderator' && $phone && qv("SELECT COUNT(*) FROM users WHERE role = 'moderator' AND phone = ? AND id != ?", [$phone, $selfId ?? 0])) $errors[] = 'Модератор з таким телефоном уже існує.';
    $mid = (int)post('moderator_id');
    if ($role === 'user' && $mid && !qv("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'moderator'", [$mid])) $errors[] = 'Неправильний модератор.';
    return [$errors, [
        'login' => $login,
        'role' => $role,
        'display_name' => mb_substr(post('display_name'), 0, 100),
        'phone' => $phone,
        'moderator_id' => $role === 'user' && $mid ? $mid : null,
        'access_until' => parse_dt(post('access_until')),
        'contact' => ['email' => mb_substr(post('email'), 0, 100), 'telegram' => mb_substr(post('telegram'), 0, 100)],
    ]];
}

function page_admin_user_new(): void {
    admin_guard();
    $app = null;
    $prefill = ['login' => '', 'display_name' => '', 'phone' => '', 'email' => '', 'telegram' => '', 'role' => 'user', 'moderator_id' => 0, 'access_until' => ''];
    $appId = (int)($_GET['app'] ?? $_POST['app'] ?? 0);
    if ($appId) {
        $app = q1("SELECT * FROM applications WHERE id = ? AND user_id IS NULL AND status IN ('approved','key_received')", [$appId]);
        if (!$app) error_page(404, 'Заявку не знайдено або для неї вже створено користувача.');
        $d = app_detail_data($app);
        $prefill = array_merge($prefill, ['display_name' => $d['name'] ?? '', 'phone' => $d['phone'] ?? '', 'email' => $d['email'] ?? '', 'telegram' => $d['telegram'] ?? '', 'moderator_id' => (int)$app['moderator_id']]);
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        [$errors, $v] = validate_user_input(null);
        if (!$errors) {
            q("INSERT INTO users(login, role, display_name, phone, contact_enc, moderator_id, status, access_until, application_id, webauthn_handle, created_at) VALUES(?,?,?,?,?,?,'pending_key',?,?,?,?)", [
                $v['login'], $v['role'], $v['display_name'], $v['phone'], enc_json($v['contact'], 'contact'), $v['moderator_id'], $v['access_until'], $app['id'] ?? null, b64u(random_bytes(32)), time(),
            ]);
            $id = (int)db()->lastInsertId();
            if ($app) q('UPDATE applications SET user_id = ?, updated_at = ? WHERE id = ?', [$id, time(), $app['id']]);
            audit('user_create', $v['login'] . ' (' . $v['role'] . ')' . ($app ? ' із заявки #' . $app['id'] : ''));
            flash('Обліковий запис створено. Тепер зареєструйте FIDO-ключ — до цього вхід неможливий.');
            redirect(url('admin_user', ['id' => $id]));
        }
        $prefill = array_merge($prefill, $_POST);
    }
    render_page_start('Новий користувач', 'admin_users');
    ?>
    <div class="card narrow"><h1>➕ Новий обліковий запис</h1>
        <?php if ($app): ?><p>Із заявки <a href="<?= h(url('app', ['id' => $app['id']])) ?>">#<?= (int)$app['id'] ?></a></p><?php endif; ?>
        <?php if ($errors): ?><div class="flash flash-err"><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div><?php endif; ?>
        <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="app" value="<?= (int)($app['id'] ?? 0) ?>">
            <label>Роль<select name="role"><?= select_options(['user' => 'Користувач', 'moderator' => 'Модератор (відповідальний)'], $prefill['role']) ?></select></label>
            <label>Логін (латиниця)<input type="text" name="login" value="<?= h($prefill['login']) ?>" required pattern="[a-zA-Z0-9_.\-]{3,32}"></label>
            <label>Ім’я / ПІБ<input type="text" name="display_name" value="<?= h($prefill['display_name']) ?>" maxlength="100"></label>
            <label>Телефон (для модератора обов’язково)<input type="text" name="phone" value="<?= h($prefill['phone']) ?>"></label>
            <label>Пошта<input type="text" name="email" value="<?= h($prefill['email']) ?>"></label>
            <label>Telegram<input type="text" name="telegram" value="<?= h($prefill['telegram']) ?>"></label>
            <label>Модератор (для користувача)<select name="moderator_id"><?= select_options(moderator_options(), $prefill['moderator_id']) ?></select></label>
            <label>Доступ до (порожньо — безстроково)<input type="datetime-local" name="access_until" value="<?= h((string)$prefill['access_until']) ?>"></label>
            <button class="btn primary">Створити і перейти до реєстрації ключа</button>
        </form>
    </div>
    <?php
    render_page_end();
}

function load_managed_user(): array {
    $usr = q1("SELECT * FROM users WHERE id = ? AND role != 'admin'", [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
    if (!$usr) error_page(404, 'Користувача не знайдено.');
    return $usr;
}

function page_admin_user(): void {
    admin_guard();
    $usr = load_managed_user();
    $contact = dec_json($usr['contact_enc'], 'contact');
    $keys = q('SELECT * FROM credentials WHERE user_id = ? ORDER BY id', [$usr['id']])->fetchAll();
    $sessions = q('SELECT * FROM sessions WHERE user_id = ? AND revoked = 0 AND last_heartbeat > ? ORDER BY last_heartbeat DESC', [$usr['id'], time() - setting_int('heartbeat_grace_s')])->fetchAll();
    $team = $usr['role'] === 'moderator' ? q("SELECT login, display_name, status FROM users WHERE moderator_id = ? ORDER BY login", [$usr['id']])->fetchAll() : [];
    render_page_start($usr['login'], 'admin_users');
    ?>
    <div class="card"><p><a href="<?= h(url('admin_users')) ?>">← До списку</a></p>
        <h1><?= h($usr['login']) ?> <span class="badge"><?= h(role_label($usr['role'])) ?></span> <span class="badge st-<?= h($usr['status']) ?>"><?= h(status_label($usr['status'])) ?></span></h1>
        <?php if ($usr['application_id']): ?><p>Заявка: <a href="<?= h(url('app', ['id' => $usr['application_id']])) ?>">#<?= (int)$usr['application_id'] ?></a></p><?php endif; ?>
        <form method="post" action="<?= h(url('admin_user_action')) ?>" class="grid2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>"><input type="hidden" name="do" value="save">
            <input type="hidden" name="login" value="<?= h($usr['login']) ?>">
            <label>Роль<select name="role"><?= select_options(['user' => 'Користувач', 'moderator' => 'Модератор'], $usr['role']) ?></select></label>
            <label>Ім’я / ПІБ<input type="text" name="display_name" value="<?= h($usr['display_name']) ?>"></label>
            <label>Телефон<input type="text" name="phone" value="<?= h($usr['phone'] ?? '') ?>"></label>
            <label>Модератор<select name="moderator_id"><?= select_options(moderator_options(), (int)$usr['moderator_id']) ?></select></label>
            <label>Пошта<input type="text" name="email" value="<?= h($contact['email'] ?? '') ?>"></label>
            <label>Telegram<input type="text" name="telegram" value="<?= h($contact['telegram'] ?? '') ?>"></label>
            <label>Доступ до<input type="datetime-local" name="access_until" value="<?= h(dt_value($usr['access_until'] ? (int)$usr['access_until'] : null)) ?>"></label>
            <div class="btns span2"><button class="btn primary">💾 Зберегти</button></div>
        </form>
        <div class="btns">
            <form method="post" action="<?= h(url('admin_user_action')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>">
                <?php if ($usr['status'] === 'blocked'): ?><button name="do" value="unblock" class="btn">Розблокувати</button>
                <?php else: ?><button name="do" value="block" class="btn danger">🔒 Заблокувати</button><?php endif; ?>
                <button name="do" value="kick" class="btn">⏏ Завершити всі сесії</button>
            </form>
            <form method="post" action="<?= h(url('admin_user_action')) ?>" data-confirm="Видалити обліковий запис безповоротно?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>"><button name="do" value="delete" class="btn danger">🗑 Видалити</button></form>
        </div>
    </div>

    <div class="card"><h2>🔑 FIDO-ключі</h2>
        <?php if (!$keys): ?><div class="flash flash-warn">Ключ не зареєстровано — користувач не може увійти.</div><?php endif; ?>
        <?php if ($keys): ?>
        <table class="tbl"><thead><tr><th>Назва</th><th>Алгоритм</th><th>Додано</th><th>Останнє використання</th><th>Лічильник</th><th></th></tr></thead><tbody>
            <?php foreach ($keys as $k): ?>
                <tr><td><?= h($k['name']) ?></td><td><?= h([-7 => 'ES256', -8 => 'EdDSA', -257 => 'RS256'][(int)$k['alg']] ?? $k['alg']) ?></td><td><?= h(fmt_time((int)$k['created_at'])) ?></td>
                    <td><?= h(fmt_time($k['last_used_at'] ? (int)$k['last_used_at'] : null)) ?></td><td><?= (int)$k['sign_count'] ?></td>
                    <td><form method="post" action="<?= h(url('admin_user_action')) ?>" data-confirm="Видалити ключ? Користувач більше не зможе ним увійти."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>"><input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>"><button name="do" value="delete_key" class="btn small danger">Видалити</button></form></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
        <h3>Зареєструвати новий ключ</h3>
        <ol class="small">
            <li>Вставте FIDO-ключ користувача в цей комп’ютер.</li>
            <li>Якщо на ключі ще немає PIN-коду, браузер запропонує його встановити. Повідомте PIN користувачу окремим каналом і попросіть змінити.</li>
            <li>Натисніть кнопку нижче і торкніться ключа.</li>
        </ol>
        <form id="fido-register" class="inline" data-begin="<?= h(url('key_begin')) ?>" data-finish="<?= h(url('key_finish')) ?>" data-user="<?= (int)$usr['id'] ?>">
            <label>Назва ключа<input type="text" name="name" value="Ключ <?= count($keys) + 1 ?>" maxlength="60"></label>
            <button type="submit" class="btn primary">🔑 Зареєструвати ключ</button>
            <div class="msg" role="status"></div>
        </form>
    </div>

    <div class="card"><h2>🟢 Активні сесії</h2>
        <?php if (!$sessions): ?><p class="muted">Немає.</p><?php else: ?>
            <table class="tbl"><thead><tr><th>IP</th><th>Вхід</th><th>Активність</th></tr></thead><tbody>
            <?php foreach ($sessions as $s): ?><tr><td><?= h($s['ip']) ?></td><td><?= h(fmt_time((int)$s['created_at'])) ?></td><td><?= h(fmt_time((int)$s['last_activity'])) ?></td></tr><?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
    </div>
    <?php if ($usr['role'] === 'moderator'): ?>
        <div class="card"><h2>👥 Команда модератора (<?= count($team) ?>)</h2>
            <?php foreach ($team as $t) echo '<div>' . h($t['login']) . ' — ' . h($t['display_name']) . ' <span class="muted">(' . h(status_label($t['status'])) . ')</span></div>'; ?>
        </div>
    <?php endif; ?>
    <div class="card"><h2>📜 Останні дії</h2><?php audit_table(q('SELECT * FROM audit WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$usr['id']])->fetchAll()); ?></div>
    <?php
    render_page_end();
}

function action_admin_user(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('admin_users'));
    $usr = load_managed_user();
    $id = (int)$usr['id'];
    switch (post('do')) {
        case 'save':
            [$errors, $v] = validate_user_input($id);
            if ($errors) { flash(implode(' ', $errors), 'err'); break; }
            q('UPDATE users SET role = ?, display_name = ?, phone = ?, contact_enc = ?, moderator_id = ?, access_until = ? WHERE id = ?', [
                $v['role'], $v['display_name'], $v['phone'], enc_json($v['contact'], 'contact'), $v['moderator_id'], $v['access_until'], $id,
            ]);
            if ($usr['role'] === 'moderator' && $v['role'] !== 'moderator') q('UPDATE users SET moderator_id = NULL WHERE moderator_id = ?', [$id]);
            audit('user_update', $usr['login']);
            flash('Збережено.');
            break;
        case 'block':
            q("UPDATE users SET status = 'blocked' WHERE id = ?", [$id]);
            sessions_revoke_user($id);
            audit('user_block', $usr['login']);
            flash('Заблоковано. Усі сесії та завантаження перервано.');
            break;
        case 'unblock':
            $hasKey = (int)qv('SELECT COUNT(*) FROM credentials WHERE user_id = ?', [$id]);
            q('UPDATE users SET status = ? WHERE id = ?', [$hasKey ? 'active' : 'pending_key', $id]);
            audit('user_unblock', $usr['login']);
            flash('Розблоковано.');
            break;
        case 'kick':
            sessions_revoke_user($id);
            audit('user_kick', $usr['login']);
            flash('Сесії завершено.');
            break;
        case 'delete_key':
            q('DELETE FROM credentials WHERE id = ? AND user_id = ?', [(int)post('key_id'), $id]);
            if (!qv('SELECT COUNT(*) FROM credentials WHERE user_id = ?', [$id]) && $usr['status'] === 'active') {
                q("UPDATE users SET status = 'pending_key' WHERE id = ?", [$id]);
            }
            sessions_revoke_user($id);
            audit('key_delete', $usr['login']);
            flash('Ключ видалено, сесії користувача завершено.');
            break;
        case 'delete':
            sessions_revoke_user($id);
            q('UPDATE users SET moderator_id = NULL WHERE moderator_id = ?', [$id]);
            q('UPDATE applications SET moderator_id = NULL, is_random = 1 WHERE moderator_id = ? AND status = ?', [$id, 'new']);
            q("DELETE FROM folder_access WHERE kind IN ('user','team') AND ref_id = ?", [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
            audit('user_delete', $usr['login']);
            flash('Обліковий запис видалено.');
            redirect(url('admin_users'));
    }
    redirect(url('admin_user', ['id' => $id]));
}

function api_key_begin(): void {
    require_xhr();
    require_login(['admin']);
    require_csrf();
    $in = json_in();
    $usr = q1("SELECT * FROM users WHERE id = ? AND role != 'admin'", [(int)($in['user_id'] ?? 0)]);
    if (!$usr) json_out(['ok' => false, 'error' => 'Користувача не знайдено.'], 404);
    $challenge = random_bytes(32);
    challenge_create('register', (int)$usr['id'], $challenge, ['name' => mb_substr((string)($in['name'] ?? ''), 0, 60)]);
    $exclude = array_column(q('SELECT cred_id FROM credentials')->fetchAll(), 'cred_id'); // один ключ — один обліковий запис
    json_out(['ok' => true, 'options' => wa_registration_options($usr, $challenge, $exclude)]);
}

function api_key_finish(): void {
    require_xhr();
    require_login(['admin']);
    require_csrf();
    $in = json_in();
    $c = challenge_take('register');
    if (!$c) json_out(['ok' => false, 'error' => 'Час вийшов. Спробуйте ще раз.'], 400);
    $usr = q1('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
    if (!$usr) json_out(['ok' => false, 'error' => 'Користувача не знайдено.'], 404);
    try {
        $k = wa_verify_registration($in['credential'] ?? [], $c['challenge_bin']);
    } catch (Throwable $e) {
        audit('key_register_fail', $usr['login'] . ': ' . $e->getMessage());
        json_out(['ok' => false, 'error' => 'Ключ не прийнято: ' . $e->getMessage()], 400);
    }
    if (qv('SELECT COUNT(*) FROM credentials WHERE cred_id = ?', [$k['cred_id']])) {
        json_out(['ok' => false, 'error' => 'Цей ключ уже зареєстровано.'], 400);
    }
    q('INSERT INTO credentials(user_id, cred_id, public_key, alg, sign_count, aaguid, name, created_at) VALUES(?,?,?,?,?,?,?,?)', [
        $usr['id'], $k['cred_id'], $k['public_key'], $k['alg'], $k['sign_count'], $k['aaguid'], $c['meta']['name'] ?: 'Ключ', time(),
    ]);
    if ($usr['status'] === 'pending_key') q("UPDATE users SET status = 'active' WHERE id = ?", [$usr['id']]);
    if ($usr['application_id']) q("UPDATE applications SET status = 'key_registered', updated_at = ? WHERE id = ? AND status IN ('approved','key_received')", [time(), $usr['application_id']]);
    audit('key_register', $usr['login'] . ' — ' . ($c['meta']['name'] ?? ''));
    flash('Ключ зареєстровано. Тепер поверніть його користувачу.');
    json_out(['ok' => true, 'redirect' => url('admin_user', ['id' => $usr['id']])]);
}
