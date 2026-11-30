<?php
defined('FDSK') || exit;

require_once __DIR__ . '/admin.php';

function moderator_options(): array {
    return [0 => t('— без модератора —')] + array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id');
}

function page_admin_users(): void {
    admin_guard();
    $role = gets('role');
    $gf = (int)gets('group');
    $users = q('SELECT u.*, m.login AS mod_login, (SELECT COUNT(*) FROM credentials c WHERE c.user_id = u.id) AS keys,
                (SELECT COUNT(*) FROM sessions s WHERE s.user_id = u.id AND s.revoked = 0 AND s.superseded_by IS NULL AND s.last_heartbeat > ?) AS online
                FROM users u LEFT JOIN users m ON m.id = u.moderator_id'
        . ' WHERE 1' . (in_array($role, ['admin', 'moderator', 'user'], true) ? ' AND u.role = ' . db()->quote($role) : '')
        . ($gf ? ' AND u.id IN (SELECT user_id FROM user_groups WHERE group_id = ' . $gf . ')' : '')
        . ' ORDER BY u.role, u.login', [time() - setting_int('heartbeat_grace_s')])->fetchAll();
    $gmap = user_groups_map(array_column($users, 'id'));
    render_page_start(t('Користувачі'), 'admin/users');
    page_header(t('Користувачі та модератори'), 'users', '', '<a class="btn primary" href="' . h(url('admin/user/new')) . '">' . icon('userplus') . h(t('Створити')) . '</a>');
    ?>
    <div class="card">
        <div class="tabs">
            <?php foreach (['' => t('Усі'), 'user' => t('Користувачі'), 'moderator' => t('Модератори'), 'admin' => t('Адміністратор')] as $k => $l): ?>
                <a href="<?= h(url('admin/users', $k ? ['role' => $k] : [])) ?>" class="<?= $k === $role ? 'active' : '' ?>"><?= h($l) ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (groups_all()): ?>
            <div class="role-filter"><a href="<?= h(url('admin/users', array_filter(['role' => $role]))) ?>" class="<?= $gf ? '' : 'on' ?>"><?= h(t('Усі ролі')) ?></a>
            <?php foreach (groups_all() as $g): ?><a href="<?= h(url('admin/users', array_filter(['role' => $role, 'group' => $g['id']]))) ?>" class="<?= $gf === (int)$g['id'] ? 'on' : '' ?>"><?= role_chip($g) ?></a><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if (!$users): ?><?= empty_state('users', t('Нікого немає.')) ?><?php else: ?>
        <div class="table-wrap"><table class="tbl"><thead><tr><th><?= h(t('Логін')) ?></th><th><?= h(t('Ім’я')) ?></th><th><?= h(t('Тип')) ?></th><th><?= h(t('Ролі')) ?></th><th><?= h(t('Модератор')) ?></th><th><?= h(t('Статус')) ?></th><th><?= h(t('Ключів')) ?></th><th><?= h(t('Доступ до')) ?></th><th><?= h(t('Останній вхід')) ?></th><th></th></tr></thead><tbody>
        <?php foreach ($users as $usr): ?>
            <tr class="<?= $usr['status'] !== 'active' ? 'row-warn' : '' ?>">
                <td><span class="dot <?= $usr['online'] ? 'on' : '' ?>"></span><b><?= h($usr['login']) ?></b></td><td><?= h($usr['display_name']) ?></td><td><?= h(role_label($usr['role'])) ?></td>
                <td><?= role_chips($gmap[(int)$usr['id']] ?? []) ?></td>
                <td><?= h($usr['mod_login'] ?? '—') ?></td><td><?= badge(status_label($usr['status']), 'st-' . $usr['status']) ?></td>
                <td><?= $usr['role'] === 'admin' ? 'TOTP' : (int)$usr['keys'] ?></td>
                <td class="nowrap"><?= h(fmt_time($usr['access_until'] ? (int)$usr['access_until'] : null)) ?></td>
                <td class="nowrap"><?= h(fmt_time($usr['last_login_at'] ? (int)$usr['last_login_at'] : null)) ?></td>
                <td><?php if ($usr['role'] !== 'admin'): ?><a class="btn small" href="<?= h(url('admin/user', ['id' => $usr['id']])) ?>"><?= h(t('Керувати')) ?></a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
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
    if ($selfId === null && !preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $login)) $errors[] = t('Логін: 3–32 символи (латиниця, цифри, _ . -).');
    if ($selfId === null && $login !== '' && qv('SELECT COUNT(*) FROM users WHERE login = ?', [$login])) $errors[] = t('Такий логін уже існує.');
    if ($phoneRaw !== '' && !$phone) $errors[] = t('Неправильний телефон.');
    if ($role === 'moderator' && !$phone) $errors[] = t('Для модератора потрібен телефон — за ним заявки автоматично прив’язуються до його команди.');
    if ($role === 'moderator' && $phone && qv("SELECT COUNT(*) FROM users WHERE role = 'moderator' AND phone = ? AND id != ?", [$phone, $selfId ?? 0])) $errors[] = t('Модератор з таким телефоном уже існує.');
    $mid = (int)post('moderator_id');
    if ($role === 'user' && $mid && !qv("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'moderator'", [$mid])) $errors[] = t('Неправильний модератор.');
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

function user_form_fields(array $v, bool $isNew, array $groupIds = []): string {
    $o = '';
    $o .= '<label>' . h(t('Тип облікового запису')) . '<select name="role">' . select_options(['user' => t('Користувач'), 'moderator' => t('Модератор (відповідальний)')], $v['role']) . '</select></label>';
    if ($isNew) $o .= '<label>' . h(t('Логін (латиниця)')) . '<input type="text" name="login" value="' . h($v['login']) . '" required pattern="[a-zA-Z0-9_.\-]{3,32}"></label>';
    else $o .= '<input type="hidden" name="login" value="' . h($v['login']) . '">';
    $o .= '<label>' . h(t('Ім’я / ПІБ')) . '<input type="text" name="display_name" value="' . h($v['display_name']) . '" maxlength="100"></label>';
    $o .= '<label>' . h(t('Телефон (для модератора обов’язково)')) . '<input type="text" name="phone" value="' . h($v['phone'] ?? '') . '"></label>';
    $o .= '<label>' . h(t('Пошта')) . '<input type="text" name="email" value="' . h($v['email'] ?? '') . '"></label>';
    $o .= '<label>Telegram<input type="text" name="telegram" value="' . h($v['telegram'] ?? '') . '"></label>';
    $o .= '<label>' . h(t('Модератор (для користувача)')) . '<select name="moderator_id">' . select_options(moderator_options(), (int)($v['moderator_id'] ?? 0)) . '</select></label>';
    $o .= '<label>' . h(t('Доступ до (порожньо — безстроково)')) . '<input type="datetime-local" name="access_until" value="' . h((string)$v['access_until']) . '"></label>';
    $o .= '<div class="span2"><label>' . h(t('Ролі (можна кілька)')) . '</label><input type="hidden" name="groups_sent" value="1">' . role_picker($groupIds) . '</div>';
    return $o;
}

function page_admin_user_new(): void {
    admin_guard();
    $app = null;
    $prefill = ['login' => '', 'display_name' => '', 'phone' => '', 'email' => '', 'telegram' => '', 'role' => 'user', 'moderator_id' => 0, 'access_until' => ''];
    $appId = (int)($_GET['app'] ?? $_POST['app'] ?? 0);
    if ($appId) {
        $app = q1("SELECT * FROM applications WHERE id = ? AND user_id IS NULL AND status IN ('approved','key_received')", [$appId]);
        if (!$app) error_page(404, t('Заявку не знайдено або для неї вже створено користувача.'));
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
            [$added] = set_user_groups($id, posted_group_ids());
            if ($added) audit('user_groups', $v['login'] . ': +' . implode(', ', $added));
            audit('user_create', $v['login'] . ' (' . $v['role'] . ')' . ($app ? ' ← app #' . $app['id'] : ''));
            flash(t('Обліковий запис створено. Тепер зареєструйте FIDO-ключ — до цього вхід неможливий.'));
            redirect(url('admin/user', ['id' => $id]));
        }
        $prefill = array_merge($prefill, array_map(fn($x) => is_string($x) ? $x : '', $_POST));
    }
    render_page_start(t('Новий користувач'), 'admin/users');
    echo back_link('admin/users', [], t('Користувачі'));
    page_header(t('Новий обліковий запис'), 'userplus', $app ? h(t('Із заявки #{0}', $app['id'])) : '');
    ?>
    <div class="card narrow-l">
        <?php if ($errors): ?><div class="flash flash-err"><?= icon('alert') ?><span><?php foreach ($errors as $e) echo h($e) . '<br>'; ?></span></div><?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="app" value="<?= (int)($app['id'] ?? 0) ?>">
            <div class="grid2"><?= user_form_fields($prefill, true, $_SERVER['REQUEST_METHOD'] === 'POST' ? posted_group_ids() : []) ?></div>
            <button class="btn primary lg"><?= icon('key') ?><?= h(t('Створити і перейти до реєстрації ключа')) ?></button>
        </form>
    </div>
    <?php
    render_page_end();
}

function load_managed_user(): array {
    $usr = q1("SELECT * FROM users WHERE id = ? AND role != 'admin'", [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
    if (!$usr) error_page(404, t('Користувача не знайдено.'));
    return $usr;
}

function user_action_form(array $usr, string $extra = ''): string {
    return '<form method="post" action="' . h(url('admin/user/action')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$usr['id'] . '">' . $extra;
}

function page_admin_user(): void {
    admin_guard();
    $usr = load_managed_user();
    $contact = dec_json($usr['contact_enc'], 'contact');
    $keys = q('SELECT * FROM credentials WHERE user_id = ? ORDER BY id', [$usr['id']])->fetchAll();
    $sessions = q('SELECT * FROM sessions WHERE user_id = ? AND revoked = 0 AND superseded_by IS NULL AND last_heartbeat > ? ORDER BY last_heartbeat DESC', [$usr['id'], time() - setting_int('heartbeat_grace_s')])->fetchAll();
    $team = $usr['role'] === 'moderator' ? q('SELECT login, display_name, status FROM users WHERE moderator_id = ? ORDER BY login', [$usr['id']])->fetchAll() : [];
    $v = $usr + $contact + ['access_until' => dt_value($usr['access_until'] ? (int)$usr['access_until'] : null)];
    $v['access_until'] = dt_value($usr['access_until'] ? (int)$usr['access_until'] : null);
    render_page_start($usr['login'], 'admin/users');
    echo back_link('admin/users', [], t('Користувачі'));
    page_header($usr['login'], 'user', badge(role_label($usr['role'])) . ' ' . badge(status_label($usr['status']), 'st-' . $usr['status'])
        . ($usr['application_id'] ? ' · <a href="' . h(url('application', ['id' => $usr['application_id']])) . '">' . h(t('Заявка #{0}', $usr['application_id'])) . '</a>' : ''),
        user_action_form($usr)
        . ($usr['status'] === 'blocked' ? '<button name="do" value="unblock" class="btn">' . icon('unlock') . h(t('Розблокувати')) . '</button>'
            : '<button name="do" value="block" class="btn danger">' . icon('lock') . h(t('Заблокувати')) . '</button>')
        . '<button name="do" value="kick" class="btn">' . icon('power') . h(t('Завершити сесії')) . '</button>'
        . '<button name="do" value="delete" class="btn danger" data-confirm="' . h(t('Видалити обліковий запис безповоротно?')) . '">' . icon('trash') . '</button></form>');
    ?>
    <?php $myGroups = user_groups_map([(int)$usr['id']])[(int)$usr['id']] ?? []; $myIds = array_map(fn($g) => (int)$g['id'], $myGroups); ?>
    <div class="card">
        <h2><?= icon('tag') ?><?= h(t('Ролі')) ?></h2>
        <div class="roles big">
            <?php foreach ($myGroups as $g): ?>
                <?= role_chip($g, user_action_form($usr, '<input type="hidden" name="group_id" value="' . (int)$g['id'] . '">') . '<button name="do" value="remove_group" title="' . h(t('Прибрати')) . '">×</button></form>') ?>
            <?php endforeach; ?>
            <?php $avail = array_filter(groups_all(), fn($g) => !in_array((int)$g['id'], $myIds, true)); ?>
            <?php if ($avail): ?>
                <details class="add-role"><summary class="btn small"><?= icon('plus') ?><?= h(t('Додати роль')) ?></summary><div class="menu">
                    <?php foreach ($avail as $g): ?><?= user_action_form($usr, '<input type="hidden" name="group_id" value="' . (int)$g['id'] . '">') ?><button name="do" value="add_group" class="g-<?= (int)$g['id'] ?>"><i></i><?= h($g['name']) ?></button></form><?php endforeach; ?>
                </div></details>
            <?php elseif (!groups_all()): ?>
                <a class="btn small" href="<?= h(url('admin/groups')) ?>"><?= icon('plus') ?><?= h(t('Створити роль')) ?></a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card key-card">
        <div class="card-head"><h2><?= icon('key') ?><?= h(t('FIDO-ключі')) ?></h2></div>
        <?php if (!$keys): ?><div class="flash flash-warn"><?= icon('alert') ?><span><?= h(t('Ключ не зареєстровано — користувач не може увійти.')) ?></span></div><?php else: ?>
        <div class="table-wrap"><table class="tbl"><thead><tr><th><?= h(t('Назва')) ?></th><th><?= h(t('Алгоритм')) ?></th><th><?= h(t('Додано')) ?></th><th><?= h(t('Останнє використання')) ?></th><th><?= h(t('Лічильник')) ?></th><th></th></tr></thead><tbody>
            <?php foreach ($keys as $k): ?>
                <tr><td><b><?= h($k['name']) ?></b></td><td><?= h([-7 => 'ES256', -8 => 'EdDSA', -257 => 'RS256'][(int)$k['alg']] ?? $k['alg']) ?></td><td class="nowrap"><?= h(fmt_time((int)$k['created_at'])) ?></td>
                    <td class="nowrap"><?= h(fmt_time($k['last_used_at'] ? (int)$k['last_used_at'] : null)) ?></td><td><?= (int)$k['sign_count'] ?></td>
                    <td><?= user_action_form($usr, '<input type="hidden" name="key_id" value="' . (int)$k['id'] . '">') ?><button name="do" value="delete_key" class="btn small danger" data-confirm="<?= h(t('Видалити ключ? Користувач більше не зможе ним увійти.')) ?>"><?= icon('trash') ?></button></form></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        <div class="register-box">
            <h3><?= h(t('Зареєструвати новий ключ')) ?></h3>
            <ol class="steps-mini">
                <li><?= h(t('Вставте FIDO-ключ користувача в цей комп’ютер.')) ?></li>
                <li><?= h(t('Якщо на ключі ще немає PIN-коду, браузер запропонує його встановити. Повідомте PIN користувачу окремим каналом і попросіть змінити.')) ?></li>
                <li><?= h(t('Натисніть кнопку нижче і торкніться ключа.')) ?></li>
            </ol>
            <form id="fido-register" class="inline" data-begin="<?= h(url('admin/key/begin')) ?>" data-finish="<?= h(url('admin/key/finish')) ?>" data-user="<?= (int)$usr['id'] ?>">
                <label><?= h(t('Назва ключа')) ?><input type="text" name="name" value="<?= h(t('Ключ {0}', count($keys) + 1)) ?>" maxlength="60"></label>
                <button type="submit" class="btn primary"><?= icon('key') ?><?= h(t('Зареєструвати ключ')) ?></button>
                <div class="msg" role="status"></div>
            </form>
        </div>
    </div>

    <div class="cols">
        <div class="card">
            <h2><?= h(t('Профіль')) ?></h2>
            <form method="post" action="<?= h(url('admin/user/action')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>"><input type="hidden" name="do" value="save">
                <div class="grid2"><?= user_form_fields($v, false, user_group_ids((int)$usr['id'])) ?></div>
                <button class="btn primary"><?= icon('save') ?><?= h(t('Зберегти')) ?></button>
            </form>
        </div>
        <div>
            <div class="card"><h2><?= h(t('Активні сесії')) ?></h2>
                <?php if (!$sessions): ?><p class="muted"><?= h(t('Немає.')) ?></p><?php else: foreach ($sessions as $s): ?>
                    <div class="row-line"><span class="dot on"></span><span class="mono"><?= h($s['ip']) ?></span><span class="muted"><?= h(fmt_time((int)$s['created_at'])) ?></span></div>
                <?php endforeach; endif; ?>
            </div>
            <?php if ($usr['role'] === 'moderator'): ?>
                <div class="card"><h2><?= h(t('Команда модератора ({0})', count($team))) ?></h2>
                    <?php if (!$team) echo '<p class="muted">' . h(t('Немає.')) . '</p>'; foreach ($team as $tm) echo '<div class="row-line"><b>' . h($tm['login']) . '</b><span>' . h($tm['display_name']) . '</span>' . badge(status_label($tm['status']), 'st-' . $tm['status']) . '</div>'; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card"><h2><?= h(t('Останні дії')) ?></h2><?php audit_table(q('SELECT * FROM audit WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$usr['id']])->fetchAll()); ?></div>
    <?php
    render_page_end();
}

function action_admin_user(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('admin/users'));
    $usr = load_managed_user();
    $id = (int)$usr['id'];
    $do_ = post('do');
    switch ($do_) {
        case 'save':
            [$errors, $v] = validate_user_input($id);
            if ($errors) { flash(implode(' ', $errors), 'err'); break; }
            q('UPDATE users SET role = ?, display_name = ?, phone = ?, contact_enc = ?, moderator_id = ?, access_until = ? WHERE id = ?', [
                $v['role'], $v['display_name'], $v['phone'], enc_json($v['contact'], 'contact'), $v['moderator_id'], $v['access_until'], $id,
            ]);
            if ($usr['role'] === 'moderator' && $v['role'] !== 'moderator') q('UPDATE users SET moderator_id = NULL WHERE moderator_id = ?', [$id]);
            if (post('groups_sent') === '1') {
                [$added, $removed] = set_user_groups($id, posted_group_ids());
                if ($added || $removed) audit('user_groups', $usr['login'] . ($added ? ' +' . implode(', ', $added) : '') . ($removed ? ' −' . implode(', ', $removed) : ''));
            }
            audit('user_update', $usr['login']);
            flash(t('Збережено.'));
            break;
        case 'add_group':
        case 'remove_group':
            $g = group_by_id((int)post('group_id'));
            if (!$g) break;
            $ids = user_group_ids($id);
            $ids = $do_ === 'add_group' ? array_merge($ids, [(int)$g['id']]) : array_diff($ids, [(int)$g['id']]);
            set_user_groups($id, $ids);
            audit('user_groups', $usr['login'] . ($do_ === 'add_group' ? ' +' : ' −') . $g['name']);
            break;
        case 'block':
            q("UPDATE users SET status = 'blocked' WHERE id = ?", [$id]);
            sessions_revoke_user($id);
            audit('user_block', $usr['login']);
            flash(t('Заблоковано. Усі сесії та завантаження перервано.'));
            break;
        case 'unblock':
            $hasKey = (int)qv('SELECT COUNT(*) FROM credentials WHERE user_id = ?', [$id]);
            q('UPDATE users SET status = ? WHERE id = ?', [$hasKey ? 'active' : 'pending_key', $id]);
            audit('user_unblock', $usr['login']);
            flash(t('Розблоковано.'));
            break;
        case 'kick':
            sessions_revoke_user($id);
            audit('user_kick', $usr['login']);
            flash(t('Сесії завершено.'));
            break;
        case 'delete_key':
            q('DELETE FROM credentials WHERE id = ? AND user_id = ?', [(int)post('key_id'), $id]);
            if (!qv('SELECT COUNT(*) FROM credentials WHERE user_id = ?', [$id]) && $usr['status'] === 'active') {
                q("UPDATE users SET status = 'pending_key' WHERE id = ?", [$id]);
            }
            sessions_revoke_user($id);
            audit('key_delete', $usr['login']);
            flash(t('Ключ видалено, сесії користувача завершено.'));
            break;
        case 'delete':
            sessions_revoke_user($id);
            q('UPDATE users SET moderator_id = NULL WHERE moderator_id = ?', [$id]);
            q("UPDATE applications SET moderator_id = NULL, is_random = 1 WHERE moderator_id = ? AND status = 'new'", [$id]);
            q("DELETE FROM folder_access WHERE kind IN ('user','team') AND ref_id = ?", [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
            audit('user_delete', $usr['login']);
            flash(t('Обліковий запис видалено.'));
            redirect(url('admin/users'));
    }
    redirect(url('admin/user', ['id' => $id]));
}

function api_key_begin(): void {
    require_xhr();
    require_login(['admin']);
    require_csrf();
    $in = json_in();
    $usr = q1("SELECT * FROM users WHERE id = ? AND role != 'admin'", [(int)($in['user_id'] ?? 0)]);
    if (!$usr) json_out(['ok' => false, 'error' => t('Користувача не знайдено.')], 404);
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
    if (!$c) json_out(['ok' => false, 'error' => t('Час вийшов. Спробуйте ще раз.')], 400);
    $usr = q1('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
    if (!$usr) json_out(['ok' => false, 'error' => t('Користувача не знайдено.')], 404);
    try {
        $k = wa_verify_registration($in['credential'] ?? [], $c['challenge_bin']);
    } catch (Throwable $e) {
        audit('key_register_fail', $usr['login'] . ': ' . $e->getMessage());
        json_out(['ok' => false, 'error' => t('Ключ не прийнято: {0}', $e->getMessage())], 400);
    }
    if (qv('SELECT COUNT(*) FROM credentials WHERE cred_id = ?', [$k['cred_id']])) {
        json_out(['ok' => false, 'error' => t('Цей ключ уже зареєстровано.')], 400);
    }
    q('INSERT INTO credentials(user_id, cred_id, public_key, alg, sign_count, aaguid, name, created_at) VALUES(?,?,?,?,?,?,?,?)', [
        $usr['id'], $k['cred_id'], $k['public_key'], $k['alg'], $k['sign_count'], $k['aaguid'], $c['meta']['name'] ?: t('Ключ'), time(),
    ]);
    if ($usr['status'] === 'pending_key') q("UPDATE users SET status = 'active' WHERE id = ?", [$usr['id']]);
    if ($usr['application_id']) q("UPDATE applications SET status = 'key_registered', updated_at = ? WHERE id = ? AND status IN ('approved','key_received')", [time(), $usr['application_id']]);
    audit('key_register', $usr['login'] . ' — ' . ($c['meta']['name'] ?? ''));
    flash(t('Ключ зареєстровано. Тепер поверніть його користувачу.'));
    json_out(['ok' => true, 'redirect' => url('admin/user', ['id' => $usr['id']])]);
}
