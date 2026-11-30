<?php
defined('FDSK') || exit;

require_once __DIR__ . '/mod.php';

function admin_guard(): array {
    $u = require_login(['admin']);
    session_touch(true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') require_csrf();
    return $u;
}

function page_admin(): void {
    admin_guard();
    $now = time();
    $grace = setting_int('heartbeat_grace_s');
    $stats = [
        'Користувачів' => qv("SELECT COUNT(*) FROM users WHERE role = 'user'"),
        'Модераторів' => qv("SELECT COUNT(*) FROM users WHERE role = 'moderator'"),
        'Онлайн зараз' => qv('SELECT COUNT(DISTINCT user_id) FROM sessions WHERE revoked = 0 AND last_heartbeat > ?', [$now - $grace]),
        'Нових заявок' => qv("SELECT COUNT(*) FROM applications WHERE status = 'new' AND is_random = 0"),
        'Випадкових реєстрацій' => qv("SELECT COUNT(*) FROM applications WHERE is_random = 1 AND status = 'new'"),
        'Очікують ключ' => qv("SELECT COUNT(*) FROM applications WHERE status IN ('approved','key_received')"),
        'Файлів' => qv('SELECT COUNT(*) FROM files'),
        'Обсяг сховища' => fmt_size(storage_usage()),
        'Активних банів' => qv('SELECT COUNT(*) FROM bans WHERE expires_at IS NULL OR expires_at > ?', [$now]),
        'Невдалих входів за 24 год' => qv("SELECT COUNT(*) FROM audit WHERE action = 'login_failed' AND ts > ?", [$now - 86400]),
    ];
    render_page_start('Панель', 'admin');
    echo '<div class="card"><h1>⚙️ Панель адміністратора</h1><div class="stats">';
    foreach ($stats as $k => $v) echo '<div class="stat"><div class="v">' . h($v) . '</div><div class="k">' . h($k) . '</div></div>';
    echo '</div></div>';
    if (!setting('np_city')) echo '<div class="flash flash-warn">Вкажіть адресу Нової пошти для отримання ключів у <a href="' . h(url('admin_settings')) . '">налаштуваннях</a>.</div>';
    if (is_file(dirname(__DIR__, 2) . '/install.php')) echo '<div class="flash flash-warn">⚠️ Файл install.php досі лежить на сервері. Видаліть його.</div>';
    echo '<div class="card"><h2>Останні події</h2>';
    audit_table(q('SELECT * FROM audit ORDER BY id DESC LIMIT 15')->fetchAll());
    echo '<p><a href="' . h(url('admin_audit')) . '">Увесь журнал →</a></p></div>';
    render_page_end();
}

function page_admin_apps(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('purge') === '1') {
        foreach (q("SELECT id FROM applications WHERE is_random = 1 AND status = 'new'")->fetchAll() as $a) app_delete((int)$a['id']);
        audit('app_purge_random');
        flash('Випадкові реєстрації видалено.');
        redirect(url('admin_apps', ['s' => 'random']));
    }
    $filter = gets('s', 'active');
    $where = [
        'active' => "status NOT IN ('done','rejected') AND is_random = 0",
        'random' => "is_random = 1 AND status = 'new'",
        'done' => "status = 'done'",
        'rejected' => "status = 'rejected'",
        'all' => '1',
    ][$filter] ?? '1';
    $apps = q("SELECT * FROM applications WHERE $where ORDER BY created_at DESC LIMIT 500")->fetchAll();
    render_page_start('Заявки', 'admin_apps');
    echo '<div class="card"><h1>📋 Заявки</h1><div class="tabs">';
    foreach (['active' => 'В роботі', 'random' => '⚠️ Випадкові', 'done' => 'Активовані', 'rejected' => 'Відхилені', 'all' => 'Усі'] as $k => $l) {
        $n = qv('SELECT COUNT(*) FROM applications WHERE ' . [
            'active' => "status NOT IN ('done','rejected') AND is_random = 0", 'random' => "is_random = 1 AND status = 'new'",
            'done' => "status = 'done'", 'rejected' => "status = 'rejected'", 'all' => '1'][$k]);
        echo '<a href="' . h(url('admin_apps', ['s' => $k])) . '" class="' . ($k === $filter ? 'active' : '') . '">' . h($l) . ' (' . (int)$n . ')</a>';
    }
    echo '</div>';
    if ($filter === 'random') {
        echo '<p class="muted">Заявки, де телефон відповідального не збігся з жодним модератором. Видаляються автоматично через ' . setting_int('random_ttl_days') . ' дн.</p>';
        if ($apps) {
            echo '<form method="post" action="' . h(url('admin_apps', ['s' => 'random'])) . '" data-confirm="Видалити всі випадкові реєстрації?">' . csrf_field() . '<button name="purge" value="1" class="btn danger">🗑 Видалити всі випадкові</button></form>';
        }
    }
    apps_table($apps, true);
    echo '</div>';
    render_page_end();
}

function page_admin_online(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sid = post('sid');
        $s = q1('SELECT s.*, u.login FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$sid]);
        if ($s && $sid !== current_session()['id']) {
            q('UPDATE sessions SET revoked = 1 WHERE id = ?', [$sid]);
            audit('session_kick', $s['login'] . ' (' . $s['ip'] . ')');
            flash('Сесію завершено. Активні завантаження перервуться.');
        }
        redirect(url('admin_online'));
    }
    $rows = q('SELECT s.*, u.login, u.role, u.display_name FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.revoked = 0 AND s.last_heartbeat > ? ORDER BY s.last_heartbeat DESC', [time() - setting_int('heartbeat_grace_s')])->fetchAll();
    render_page_start('Онлайн', 'admin_online');
    echo '<div class="card"><h1>🟢 Зараз на сайті</h1>';
    if (!$rows) echo '<p class="muted">Нікого немає.</p>';
    else {
        echo '<table class="tbl"><thead><tr><th>Користувач</th><th>Роль</th><th>IP</th><th>Вхід</th><th>Остання активність</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $me = $r['id'] === current_session()['id'];
            echo '<tr><td>' . h($r['login']) . ' <span class="muted">' . h($r['display_name']) . '</span></td><td>' . h(role_label($r['role'])) . '</td><td>' . h($r['ip']) . '</td>'
                . '<td>' . h(fmt_time((int)$r['created_at'])) . '</td><td>' . h(fmt_time((int)$r['last_activity'])) . '</td><td>'
                . ($me ? '<span class="muted">це ви</span>' : '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="sid" value="' . h($r['id']) . '"><button class="btn small danger">Завершити</button></form>')
                . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
    render_page_end();
}

function audit_table(array $rows): void {
    if (!$rows) { echo '<p class="muted">Записів немає.</p>'; return; }
    echo '<table class="tbl small"><thead><tr><th>Час</th><th>Хто</th><th>IP</th><th>Дія</th><th>Деталі</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $cls = in_array($r['action'], ['login_failed', 'ban', 'csrf_fail', 'forbidden', 'download_aborted', 'download_denied', 'login_denied'], true) ? ' class="row-warn"' : '';
        echo '<tr' . $cls . '><td>' . h(date('d.m.Y H:i:s', (int)$r['ts'])) . '</td><td>' . h($r['login'] ?? '—') . '</td><td>' . h($r['ip']) . '</td><td>' . h($r['action']) . '</td><td>' . h($r['details']) . '</td></tr>';
    }
    echo '</tbody></table>';
}

function page_admin_audit(): void {
    admin_guard();
    $where = [];
    $params = [];
    $fUser = gets('user');
    $fAction = gets('action');
    $fIp = gets('ip');
    if ($fUser !== '') { $where[] = 'login = ?'; $params[] = $fUser; }
    if ($fAction !== '') { $where[] = 'action = ?'; $params[] = $fAction; }
    if ($fIp !== '') { $where[] = 'ip = ?'; $params[] = $fIp; }
    $page = max(1, (int)($_GET['p'] ?? 1));
    $sql = 'SELECT * FROM audit' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200 OFFSET ' . (($page - 1) * 200);
    $rows = q($sql, $params)->fetchAll();
    $actions = array_column(q('SELECT DISTINCT action FROM audit ORDER BY action')->fetchAll(), 'action', 'action');
    render_page_start('Журнал', 'admin_audit');
    ?>
    <div class="card"><h1>📜 Журнал дій</h1>
        <form method="get" class="inline">
            <input type="hidden" name="r" value="admin_audit">
            <label>Користувач<input type="text" name="user" value="<?= h($fUser) ?>"></label>
            <label>Дія<select name="action"><option value="">усі</option><?= select_options($actions, $fAction) ?></select></label>
            <label>IP<input type="text" name="ip" value="<?= h($fIp) ?>"></label>
            <button class="btn">Фільтр</button>
        </form>
        <?php audit_table($rows); ?>
        <p class="pager">
            <?php if ($page > 1): ?><a href="<?= h(url('admin_audit', ['user' => $fUser, 'action' => $fAction, 'ip' => $fIp, 'p' => $page - 1])) ?>">← Новіші</a><?php endif; ?>
            <?php if (count($rows) === 200): ?><a href="<?= h(url('admin_audit', ['user' => $fUser, 'action' => $fAction, 'ip' => $fIp, 'p' => $page + 1])) ?>">Старіші →</a><?php endif; ?>
        </p>
    </div>
    <?php
    render_page_end();
}

function page_admin_bans(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('do') === 'add') {
            $ip = post('ip');
            if (!filter_var($ip, FILTER_VALIDATE_IP)) { flash('Неправильна IP-адреса.', 'err'); redirect(url('admin_bans')); }
            if ($ip === client_ip()) { flash('Не можна заблокувати власну адресу.', 'err'); redirect(url('admin_bans')); }
            $min = (int)post('minutes');
            ban_ip($ip, $min > 0 ? $min : null, post('reason') ?: 'Вручну адміністратором');
            flash('IP заблоковано.');
        } elseif (post('do') === 'remove') {
            $b = q1('SELECT * FROM bans WHERE id = ?', [(int)post('id')]);
            if ($b) {
                q('DELETE FROM bans WHERE ip = ?', [$b['ip']]);
                rate_reset('login:' . $b['ip']);
                audit('unban', $b['ip']);
                flash('Бан знято.');
            }
        }
        redirect(url('admin_bans'));
    }
    $rows = q('SELECT * FROM bans WHERE expires_at IS NULL OR expires_at > ? ORDER BY id DESC', [time()])->fetchAll();
    render_page_start('Бани', 'admin_bans');
    ?>
    <div class="card"><h1>🚫 Заблоковані адреси</h1>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="add">
            <label>IP<input type="text" name="ip" required></label>
            <label>Хвилин (0 — назавжди)<input type="number" name="minutes" value="0" min="0"></label>
            <label>Причина<input type="text" name="reason" maxlength="200"></label>
            <button class="btn danger">Заблокувати</button>
        </form>
        <?php if (!$rows): ?><p class="muted">Активних банів немає.</p><?php else: ?>
        <table class="tbl"><thead><tr><th>IP</th><th>Причина</th><th>З</th><th>До</th><th></th></tr></thead><tbody>
            <?php foreach ($rows as $b): ?>
                <tr><td><?= h($b['ip']) ?></td><td><?= h($b['reason']) ?></td><td><?= h(fmt_time((int)$b['created_at'])) ?></td><td><?= $b['expires_at'] ? h(fmt_time((int)$b['expires_at'])) : 'назавжди' ?></td>
                    <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn small">Зняти</button></form></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
        <p class="muted small">Тимчасовий бан ставиться автоматично після <?= setting_int('login_max_attempts') ?> невдалих спроб входу за 15 хвилин (на <?= setting_int('ban_minutes') ?> хв).</p>
    </div>
    <?php
    render_page_end();
}

function page_admin_announce(): void {
    $u = admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $do = post('do');
        $id = (int)post('id');
        $level = in_array(post('level'), ['info', 'warning', 'critical'], true) ? post('level') : 'info';
        $text = mb_substr(post('text'), 0, 2000);
        $start = parse_dt(post('starts_at'));
        $end = parse_dt(post('ends_at'));
        if ($do === 'save' && $text !== '') {
            if ($id) {
                q('UPDATE announcements SET level = ?, text = ?, starts_at = ?, ends_at = ?, active = ? WHERE id = ?', [$level, $text, $start, $end, post('active') ? 1 : 0, $id]);
            } else {
                q('INSERT INTO announcements(level, text, starts_at, ends_at, active, created_by, created_at) VALUES(?,?,?,?,1,?,?)', [$level, $text, $start, $end, $u['id'], time()]);
            }
            audit('announcement_save', mb_substr($text, 0, 100));
            flash('Оголошення збережено. Користувачі онлайн побачать його протягом кількох секунд.');
        } elseif ($do === 'delete' && $id) {
            q('DELETE FROM announcements WHERE id = ?', [$id]);
            audit('announcement_delete', '#' . $id);
            flash('Оголошення видалено.');
        }
        redirect(url('admin_announce'));
    }
    $rows = q('SELECT * FROM announcements ORDER BY id DESC')->fetchAll();
    $levels = ['info' => 'ℹ️ Інформація', 'warning' => '⚠️ Попередження', 'critical' => '🛑 Критично'];
    render_page_start('Оголошення', 'admin_announce');
    ?>
    <div class="card"><h1>📢 Оголошення для користувачів</h1>
        <p class="muted">Бачать лише авторизовані користувачі: ті, хто зараз на сайті (з’являється без перезавантаження), і ті, хто увійде пізніше. Наприклад: «Оновлення з 22:00 до 23:00, можливі перебої».</p>
        <?php foreach (array_merge([['id' => 0, 'level' => 'info', 'text' => '', 'starts_at' => null, 'ends_at' => null, 'active' => 1]], $rows) as $a): ?>
            <form method="post" class="ann-edit <?= $a['id'] ? 'ann-' . h($a['level']) : 'new' ?>"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <h3><?= $a['id'] ? 'Оголошення #' . (int)$a['id'] : '➕ Нове оголошення' ?></h3>
                <label>Текст<textarea name="text" rows="2" maxlength="2000" required><?= h($a['text']) ?></textarea></label>
                <div class="inline">
                    <label>Рівень<select name="level"><?= select_options($levels, $a['level']) ?></select></label>
                    <label>Показувати з<input type="datetime-local" name="starts_at" value="<?= h(dt_value($a['starts_at'] ? (int)$a['starts_at'] : null)) ?>"></label>
                    <label>до<input type="datetime-local" name="ends_at" value="<?= h(dt_value($a['ends_at'] ? (int)$a['ends_at'] : null)) ?>"></label>
                    <?php if ($a['id']): ?><label class="check"><input type="checkbox" name="active" value="1" <?= $a['active'] ? 'checked' : '' ?>> активне</label><?php endif; ?>
                    <button name="do" value="save" class="btn primary">Зберегти</button>
                    <?php if ($a['id']): ?><button name="do" value="delete" class="btn danger">Видалити</button><?php endif; ?>
                </div>
            </form>
        <?php endforeach; ?>
    </div>
    <?php
    render_page_end();
}

function settings_schema(): array {
    return [
        'Реєстрація' => [
            'registration_open' => ['Приймати нові заявки', 'bool'],
            'apply_per_ip_per_day' => ['Заявок з однієї IP на добу', 'int'],
            'random_ttl_days' => ['Автовидалення випадкових реєстрацій через (днів)', 'int'],
            'rejected_ttl_days' => ['Автовидалення відхилених заявок через (днів)', 'int'],
            'delete_photo_on_activation' => ['Видаляти фото документа після активації доступу', 'bool'],
        ],
        'Нова пошта (куди надсилати ключі)' => [
            'np_city' => ['Місто', 'text'],
            'np_branch' => ['Відділення / поштомат №', 'text'],
            'np_recipient' => ['Отримувач (ПІБ)', 'text'],
            'np_phone' => ['Телефон отримувача', 'text'],
            'key_instructions' => ['Вимоги до ключа (бачить заявник після схвалення)', 'textarea'],
        ],
        'Сесії' => [
            'session_idle_min' => ['Завершувати сесію після бездіяльності (хв)', 'int'],
            'session_absolute_h' => ['Максимальна тривалість сесії (год)', 'int'],
            'heartbeat_grace_s' => ['Завершувати сесію, якщо сторінку закрито понад (с)', 'int'],
            'logout_on_leave' => ['Виходити одразу, коли користувач залишає сайт', 'bool'],
            'leave_grace_s' => ['…через (с), якщо не повернувся', 'int'],
            'download_grace_s' => ['Переривати завантаження, якщо немає сигналу від сторінки (с)', 'int'],
        ],
        'Безпека' => [
            'uv_required' => ['Вимагати PIN-код FIDO-ключа', 'bool'],
            'login_max_attempts' => ['Невдалих спроб входу до бану (за 15 хв)', 'int'],
            'ban_minutes' => ['Тривалість автоматичного бану (хв)', 'int'],
            'max_upload_mb' => ['Максимальний розмір файлу (МБ)', 'int'],
        ],
    ];
}

function page_admin_settings(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (settings_schema() as $group) {
            foreach ($group as $k => [$label, $type]) {
                if ($type === 'bool') $v = post($k) ? '1' : '0';
                elseif ($type === 'int') $v = (string)max(0, (int)post($k));
                else $v = mb_substr(post($k), 0, 2000);
                setting_set($k, $v);
            }
        }
        audit('settings_save');
        flash('Налаштування збережено.');
        redirect(url('admin_settings'));
    }
    render_page_start('Налаштування', 'admin_settings');
    echo '<div class="card"><h1>🔧 Налаштування</h1><form method="post" class="stack">' . csrf_field();
    foreach (settings_schema() as $title => $group) {
        echo '<fieldset><legend>' . h($title) . '</legend>';
        foreach ($group as $k => [$label, $type]) {
            $v = setting($k);
            if ($type === 'bool') echo '<label class="check"><input type="checkbox" name="' . h($k) . '" value="1"' . ($v === '1' ? ' checked' : '') . '> ' . h($label) . '</label>';
            elseif ($type === 'textarea') echo '<label>' . h($label) . '<textarea name="' . h($k) . '" rows="3">' . h($v) . '</textarea></label>';
            else echo '<label>' . h($label) . '<input type="' . ($type === 'int' ? 'number' : 'text') . '" name="' . h($k) . '" value="' . h($v) . '"></label>';
        }
        echo '</fieldset>';
    }
    echo '<button class="btn primary">Зберегти</button></form>';
    echo '<p><a href="' . h(url('admin_security')) . '">🔐 Пароль, 2FA і резервні коди адміністратора →</a></p>';
    echo '<p class="muted small">Адреса входу адміністратора: <code>' . h(base_url() . '/' . url('adm-' . cfg('admin_slug'))) . '</code> — збережіть її в надійному місці.</p></div>';
    render_page_end();
}

function page_admin_security(): void {
    $u = admin_guard();
    $newCodes = null;
    $newSecret = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['totp_confirm'])) {
        // Підтвердження нового секрету 2FA кодом із додатку
        $c = challenge_take('totp_reset');
        $sec = $c && (int)$c['user_id'] === (int)$u['id'] ? $c['challenge_bin'] : null;
        $st = $sec ? totp_verify($sec, post('new_code')) : null;
        if ($st !== null) {
            q('UPDATE users SET totp_secret_enc = ?, totp_last_step = ? WHERE id = ?', [enc_str($sec, 'totp'), $st, $u['id']]);
            audit('admin_totp_reset');
            flash('Новий секрет 2FA активовано. Старий запис у додатку можна видалити.');
        } else {
            flash('Код не підійшов або час вийшов. 2FA не змінено.', 'err');
        }
        redirect(url('admin_security'));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $secret = dec_str($u['totp_secret_enc'], 'totp');
        $step = $secret ? totp_verify($secret, post('code'), (int)$u['totp_last_step']) : null;
        if ($step === null || !password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            audit('admin_security_fail', post('do'));
            flash('Невірний поточний пароль або код 2FA.', 'err');
            redirect(url('admin_security'));
        }
        q('UPDATE users SET totp_last_step = ? WHERE id = ?', [$step, $u['id']]);
        switch (post('do')) {
            case 'password':
                $p1 = (string)($_POST['new_password'] ?? '');
                if (mb_strlen($p1) < 12 || $p1 !== ($_POST['new_password2'] ?? '')) {
                    flash('Новий пароль: щонайменше 12 символів, обидва поля мають збігатися.', 'err');
                    break;
                }
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $u['id']]);
                q('UPDATE sessions SET revoked = 1 WHERE user_id = ? AND id != ?', [$u['id'], current_session()['id']]);
                audit('admin_password_change');
                flash('Пароль змінено. Інші сесії адміністратора завершено.');
                break;
            case 'recovery':
                $newCodes = recovery_codes_generate();
                q('UPDATE users SET recovery_codes = ? WHERE id = ?', [recovery_codes_hash($newCodes), $u['id']]);
                audit('admin_recovery_regen');
                break;
            case 'totp':
                $newSecret = totp_new_secret();
                challenge_create('totp_reset', (int)$u['id'], $newSecret, [], 600);
                break;
        }
        if (!$newCodes && !$newSecret) redirect(url('admin_security'));
    }
    render_page_start('Безпека адміністратора', 'admin_settings');
    echo '<div class="card narrow"><h1>🔐 Безпека адміністратора</h1>';
    if ($newCodes) {
        echo '<div class="flash flash-warn">Нові резервні коди (старі більше не діють). Збережіть їх офлайн — вони показуються один раз:</div><pre class="codes">' . h(implode("\n", $newCodes)) . '</pre>';
    }
    if ($newSecret) {
        $uri = totp_uri($newSecret, $u['login'], cfg('site_name', 'FDSK'));
        echo '<div class="flash flash-warn">Відскануйте новий QR-код і введіть код для підтвердження. Доки не підтвердите, діє старий.</div>';
        echo '<div class="qr" data-qr="' . h($uri) . '"></div><p class="mono">' . h(chunk_split($newSecret, 4, ' ')) . '</p>';
        echo '<form method="post" action="' . h(url('admin_security', ['totp_confirm' => 1])) . '">' . csrf_field()
            . '<label>Код з нового запису в додатку<input type="text" name="new_code" required inputmode="numeric" maxlength="6"></label><button class="btn primary">Підтвердити</button></form>';
    }
    ?>
    <h3>Змінити пароль</h3>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="do" value="password">
        <label>Поточний пароль<input type="password" name="password" required autocomplete="current-password"></label>
        <label>Код 2FA<input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label>
        <label>Новий пароль (від 12 символів)<input type="password" name="new_password" required minlength="12" autocomplete="new-password"></label>
        <label>Повторіть новий пароль<input type="password" name="new_password2" required minlength="12" autocomplete="new-password"></label>
        <button class="btn primary">Змінити пароль</button>
    </form>
    <h3>Перевипустити 2FA або резервні коди</h3>
    <form method="post" class="stack"><?= csrf_field() ?>
        <label>Поточний пароль<input type="password" name="password" required autocomplete="current-password"></label>
        <label>Код 2FA<input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label>
        <div class="btns"><button name="do" value="totp" class="btn">📱 Новий секрет 2FA</button><button name="do" value="recovery" class="btn">🧾 Нові резервні коди</button></div>
        <p class="muted small">Залишилось резервних кодів: <?= count(json_decode($u['recovery_codes'] ?? '[]', true) ?: []) ?></p>
    </form>
    </div>
    <?php
    render_page_end(['qrcode.js']);
}
