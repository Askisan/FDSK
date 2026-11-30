<?php
defined('FDSK') || exit;

require_once __DIR__ . '/mod.php';

function admin_guard(): array {
    $u = require_login(['admin']);
    session_touch(true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') require_csrf();
    return $u;
}

function stat_tile(string $icon, $value, string $label, string $href = '', string $kind = ''): string {
    $inner = '<div class="stat-ic">' . icon($icon) . '</div><div><div class="v">' . h($value) . '</div><div class="k">' . h($label) . '</div></div>';
    return $href ? '<a class="stat ' . h($kind) . '" href="' . h($href) . '">' . $inner . '</a>' : '<div class="stat ' . h($kind) . '">' . $inner . '</div>';
}

function page_admin(): void {
    admin_guard();
    $now = time();
    $grace = setting_int('heartbeat_grace_s');
    $random = (int)qv("SELECT COUNT(*) FROM applications WHERE is_random = 1 AND status = 'new'");
    render_page_start(t('Огляд'), 'admin');
    page_header(t('Огляд'), 'grid', h(t('Стан сховища на {0}', fmt_time($now))));
    echo '<div class="stats">'
        . stat_tile('inbox', qv("SELECT COUNT(*) FROM applications WHERE status = 'new' AND is_random = 0"), t('Нових заявок'), url('admin/apps'), 'accent')
        . stat_tile('package', qv("SELECT COUNT(*) FROM applications WHERE status IN ('approved','key_received')"), t('Очікують ключ'), url('admin/apps'))
        . stat_tile('alert', $random, t('Випадкових реєстрацій'), url('admin/apps', ['s' => 'random']), $random ? 'warn' : '')
        . stat_tile('activity', qv('SELECT COUNT(DISTINCT user_id) FROM sessions WHERE revoked = 0 AND superseded_by IS NULL AND last_heartbeat > ?', [$now - $grace]), t('Онлайн зараз'), url('admin/online'))
        . stat_tile('users', qv("SELECT COUNT(*) FROM users WHERE role = 'user'"), t('Користувачів'), url('admin/users', ['role' => 'user']))
        . stat_tile('shield', qv("SELECT COUNT(*) FROM users WHERE role = 'moderator'"), t('Модераторів'), url('admin/users', ['role' => 'moderator']))
        . stat_tile('file', qv('SELECT COUNT(*) FROM files'), t('Файлів'), url('admin/folders'))
        . stat_tile('folder', fmt_size(storage_usage()), t('Обсяг сховища'), url('admin/folders'))
        . stat_tile('ban', qv('SELECT COUNT(*) FROM bans WHERE expires_at IS NULL OR expires_at > ?', [$now]), t('Активних банів'), url('admin/bans'))
        . stat_tile('lock', qv("SELECT COUNT(*) FROM audit WHERE action = 'login_failed' AND ts > ?", [$now - 86400]), t('Невдалих входів за 24 год'), url('admin/audit', ['action' => 'login_failed']))
        . '</div>';
    if (!setting('np_city')) echo '<div class="flash flash-warn">' . icon('alert') . '<span>' . h(t('Вкажіть адресу Нової пошти для отримання ключів у налаштуваннях.')) . ' <a href="' . h(url('admin/settings')) . '">' . h(t('Налаштування')) . ' →</a></span></div>';
    if (is_file(dirname(__DIR__, 2) . '/upd.php')) {
        echo version_compare(setting('app_version') ?: '2.0.0', FDSK_VERSION, '<')
            ? '<div class="flash flash-warn">' . icon('refresh') . '<span>' . h(t('Файли оновлено до версії {0}. Завершіть оновлення:', FDSK_VERSION)) . ' <a href="' . h(base_path() . (cfg('pretty_urls') ? '/upd' : '/upd.php')) . '"><b>' . h(t('відкрити майстер оновлення')) . ' →</b></a></span></div>'
            : '<div class="flash flash-err">' . icon('alert') . '<span>' . h(t('Файл upd.php досі лежить на сервері. Видаліть його.')) . '</span></div>';
    }
    if (is_file(dirname(__DIR__, 2) . '/install.php')) echo '<div class="flash flash-err">' . icon('alert') . '<span>' . h(t('Файл install.php досі лежить на сервері. Видаліть його.')) . '</span></div>';
    echo '<div class="card"><div class="card-head"><h2>' . h(t('Останні події')) . '</h2><a href="' . h(url('admin/audit')) . '">' . h(t('Увесь журнал')) . ' →</a></div>';
    audit_table(q('SELECT * FROM audit ORDER BY id DESC LIMIT 12')->fetchAll());
    echo '</div>';
    render_page_end();
}

function app_filters(): array {
    return [
        'active' => [t('В роботі'), "status NOT IN ('done','rejected') AND is_random = 0"],
        'random' => [t('Випадкові'), "is_random = 1 AND status = 'new'"],
        'done' => [t('Активовані'), "status = 'done'"],
        'rejected' => [t('Відхилені'), "status = 'rejected'"],
        'all' => [t('Усі'), '1'],
    ];
}

function page_admin_apps(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('purge') === '1') {
        foreach (q("SELECT id FROM applications WHERE is_random = 1 AND status = 'new'")->fetchAll() as $a) app_delete((int)$a['id']);
        audit('app_purge_random');
        flash(t('Випадкові реєстрації видалено.'));
        redirect(url('admin/apps', ['s' => 'random']));
    }
    $filters = app_filters();
    $filter = isset($filters[gets('s')]) ? gets('s') : 'active';
    $apps = q('SELECT * FROM applications WHERE ' . $filters[$filter][1] . ' ORDER BY created_at DESC LIMIT 500')->fetchAll();
    render_page_start(t('Заявки'), 'admin/apps');
    page_header(t('Заявки'), 'inbox');
    echo '<div class="card"><div class="tabs">';
    foreach ($filters as $k => [$l, $where]) {
        $n = (int)qv('SELECT COUNT(*) FROM applications WHERE ' . $where);
        echo '<a href="' . h(url('admin/apps', ['s' => $k])) . '" class="' . ($k === $filter ? 'active' : '') . '">' . h($l) . ' <span class="count">' . $n . '</span></a>';
    }
    echo '</div>';
    if ($filter === 'random') {
        echo '<div class="hint">' . icon('info') . '<span>' . h(t('Заявки, де телефон відповідального не збігся з жодним модератором. Видаляються автоматично через {0} дн.', setting_int('random_ttl_days'))) . '</span></div>';
        if ($apps) echo '<form method="post" class="inline">' . csrf_field() . '<button name="purge" value="1" class="btn danger" data-confirm="' . h(t('Видалити всі випадкові реєстрації?')) . '">' . icon('trash') . h(t('Видалити всі випадкові')) . '</button></form>';
    }
    apps_table($apps);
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
            flash(t('Сесію завершено. Активні завантаження перервуться.'));
        }
        redirect(url('admin/online'));
    }
    $rows = q('SELECT s.*, u.login, u.role, u.display_name FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.revoked = 0 AND s.superseded_by IS NULL AND s.last_heartbeat > ? ORDER BY s.last_heartbeat DESC', [time() - setting_int('heartbeat_grace_s')])->fetchAll();
    render_page_start(t('Онлайн'), 'admin/online');
    page_header(t('Зараз на сайті'), 'activity', h(t('Сесій: {0}', count($rows))));
    echo '<div class="card">';
    if (!$rows) echo empty_state('activity', t('Нікого немає.'));
    else {
        echo '<div class="table-wrap"><table class="tbl"><thead><tr><th>' . h(t('Користувач')) . '</th><th>' . h(t('Тип')) . '</th><th>IP</th><th>' . h(t('Стан')) . '</th><th>' . h(t('Вхід')) . '</th><th>' . h(t('Остання активність')) . '</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $me = $r['id'] === current_session()['id'];
            $state = session_state($r);
            echo '<tr><td><span class="dot on"></span><b>' . h($r['login']) . '</b> <span class="muted">' . h($r['display_name']) . '</span></td><td>' . h(role_label($r['role'])) . '</td><td class="mono">' . h($r['ip']) . '</td>'
                . '<td>' . ($state === 'idle' ? badge(t('бездіяльність'), 'warn') : badge(t('активна'), 'st-active')) . '</td>'
                . '<td class="nowrap">' . h(fmt_time((int)$r['created_at'])) . '</td><td class="nowrap">' . h(fmt_time((int)$r['last_activity'])) . '</td><td>'
                . ($me ? '<span class="muted">' . h(t('це ви')) . '</span>' : '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="sid" value="' . h($r['id']) . '"><button class="btn small danger">' . icon('power') . h(t('Завершити')) . '</button></form>')
                . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
    render_page_end();
}

function audit_table(array $rows): void {
    if (!$rows) { echo empty_state('list', t('Записів немає.')); return; }
    $warn = ['login_failed', 'ban', 'csrf_fail', 'forbidden', 'download_aborted', 'download_denied', 'login_denied', 'admin_security_fail', 'key_register_fail'];
    echo '<div class="table-wrap"><table class="tbl small"><thead><tr><th>' . h(t('Час')) . '</th><th>' . h(t('Хто')) . '</th><th>IP</th><th>' . h(t('Дія')) . '</th><th>' . h(t('Деталі')) . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr' . (in_array($r['action'], $warn, true) ? ' class="row-warn"' : '') . '><td class="nowrap">' . h(date('d.m.Y H:i:s', (int)$r['ts'])) . '</td><td>' . h($r['login'] ?? '—') . '</td><td class="mono">' . h($r['ip']) . '</td><td><code>' . h($r['action']) . '</code></td><td>' . h($r['details']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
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
    $page = max(1, (int)gets('p', '1'));
    $rows = q('SELECT * FROM audit' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200 OFFSET ' . (($page - 1) * 200), $params)->fetchAll();
    $actions = array_column(q('SELECT DISTINCT action FROM audit ORDER BY action')->fetchAll(), 'action', 'action');
    render_page_start(t('Журнал'), 'admin/audit');
    page_header(t('Журнал дій'), 'list');
    $filt = ['user' => $fUser, 'action' => $fAction, 'ip' => $fIp];
    ?>
    <div class="card">
        <form method="get" action="<?= h(url('admin/audit')) ?>" class="inline filters">
            <?php if (!cfg('pretty_urls')): ?><input type="hidden" name="r" value="admin/audit"><?php endif; ?>
            <label><?= h(t('Користувач')) ?><input type="text" name="user" value="<?= h($fUser) ?>"></label>
            <label><?= h(t('Дія')) ?><select name="action"><option value=""><?= h(t('усі')) ?></option><?= select_options($actions, $fAction) ?></select></label>
            <label>IP<input type="text" name="ip" value="<?= h($fIp) ?>"></label>
            <button class="btn"><?= icon('search') ?><?= h(t('Фільтр')) ?></button>
        </form>
        <?php audit_table($rows); ?>
        <div class="pager">
            <?php if ($page > 1): ?><a class="btn small" href="<?= h(url('admin/audit', $filt + ['p' => $page - 1])) ?>">← <?= h(t('Новіші')) ?></a><?php endif; ?>
            <?php if (count($rows) === 200): ?><a class="btn small" href="<?= h(url('admin/audit', $filt + ['p' => $page + 1])) ?>"><?= h(t('Старіші')) ?> →</a><?php endif; ?>
        </div>
    </div>
    <?php
    render_page_end();
}

function page_admin_bans(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('do') === 'add') {
            $ip = post('ip');
            if (!filter_var($ip, FILTER_VALIDATE_IP)) { flash(t('Неправильна IP-адреса.'), 'err'); redirect(url('admin/bans')); }
            if ($ip === client_ip()) { flash(t('Не можна заблокувати власну адресу.'), 'err'); redirect(url('admin/bans')); }
            $min = (int)post('minutes');
            ban_ip($ip, $min > 0 ? $min : null, post('reason') ?: t('Вручну адміністратором'));
            flash(t('IP заблоковано.'));
        } elseif (post('do') === 'remove') {
            $b = q1('SELECT * FROM bans WHERE id = ?', [(int)post('id')]);
            if ($b) {
                q('DELETE FROM bans WHERE ip = ?', [$b['ip']]);
                rate_reset('login:' . $b['ip']);
                audit('unban', $b['ip']);
                flash(t('Бан знято.'));
            }
        }
        redirect(url('admin/bans'));
    }
    $rows = q('SELECT * FROM bans WHERE expires_at IS NULL OR expires_at > ? ORDER BY id DESC', [time()])->fetchAll();
    render_page_start(t('Бани'), 'admin/bans');
    page_header(t('Заблоковані адреси'), 'ban', h(t('Тимчасовий бан ставиться автоматично після {0} невдалих спроб входу за 15 хвилин (на {1} хв).', setting_int('login_max_attempts'), setting_int('ban_minutes'))));
    ?>
    <div class="card">
        <h2><?= h(t('Заблокувати адресу')) ?></h2>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="add">
            <label>IP<input type="text" name="ip" required></label>
            <label><?= h(t('Хвилин (0 — назавжди)')) ?><input type="number" name="minutes" value="0" min="0"></label>
            <label class="grow"><?= h(t('Причина')) ?><input type="text" name="reason" maxlength="200"></label>
            <button class="btn danger"><?= icon('ban') ?><?= h(t('Заблокувати')) ?></button>
        </form>
    </div>
    <div class="card">
        <?php if (!$rows): ?><?= empty_state('shieldcheck', t('Активних банів немає.')) ?><?php else: ?>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>IP</th><th><?= h(t('Причина')) ?></th><th><?= h(t('З')) ?></th><th><?= h(t('До')) ?></th><th></th></tr></thead><tbody>
            <?php foreach ($rows as $b): ?>
                <tr><td class="mono"><?= h($b['ip']) ?></td><td><?= h($b['reason']) ?></td><td class="nowrap"><?= h(fmt_time((int)$b['created_at'])) ?></td><td class="nowrap"><?= $b['expires_at'] ? h(fmt_time((int)$b['expires_at'])) : h(t('назавжди')) ?></td>
                    <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn small"><?= icon('unlock') ?><?= h(t('Зняти')) ?></button></form></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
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
            flash(t('Оголошення збережено. Користувачі онлайн побачать його протягом кількох секунд.'));
        } elseif ($do === 'delete' && $id) {
            q('DELETE FROM announcements WHERE id = ?', [$id]);
            audit('announcement_delete', '#' . $id);
            flash(t('Оголошення видалено.'));
        }
        redirect(url('admin/announcements'));
    }
    $rows = q('SELECT * FROM announcements ORDER BY id DESC')->fetchAll();
    $levels = ['info' => t('Інформація'), 'warning' => t('Попередження'), 'critical' => t('Критично')];
    render_page_start(t('Оголошення'), 'admin/announcements');
    page_header(t('Оголошення'), 'megaphone', h(t('Бачать лише авторизовані користувачі: ті, хто зараз на сайті (з’являється без перезавантаження), і ті, хто увійде пізніше.')));
    foreach (array_merge([['id' => 0, 'level' => 'info', 'text' => '', 'starts_at' => null, 'ends_at' => null, 'active' => 1]], $rows) as $a): ?>
        <form method="post" class="card ann-edit <?= $a['id'] ? 'lvl-' . h($a['level']) : 'new' ?>"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <h2><?= $a['id'] ? h(t('Оголошення #{0}', $a['id'])) . ' ' . ($a['active'] ? badge(t('активне'), 'st-active') : badge(t('вимкнене'))) : icon('plus') . h(t('Нове оголошення')) ?></h2>
            <label><?= h(t('Текст')) ?><textarea name="text" rows="2" maxlength="2000" required placeholder="<?= h(t('Напр.: Оновлення з 22:00 до 23:00, можливі перебої')) ?>"><?= h($a['text']) ?></textarea></label>
            <div class="inline">
                <label><?= h(t('Рівень')) ?><select name="level"><?= select_options($levels, $a['level']) ?></select></label>
                <label><?= h(t('Показувати з')) ?><input type="datetime-local" name="starts_at" value="<?= h(dt_value($a['starts_at'] ? (int)$a['starts_at'] : null)) ?>"></label>
                <label><?= h(t('до')) ?><input type="datetime-local" name="ends_at" value="<?= h(dt_value($a['ends_at'] ? (int)$a['ends_at'] : null)) ?>"></label>
                <?php if ($a['id']): ?><label class="check"><input type="checkbox" name="active" value="1" <?= $a['active'] ? 'checked' : '' ?>> <?= h(t('активне')) ?></label><?php endif; ?>
            </div>
            <div class="btns">
                <button name="do" value="save" class="btn primary"><?= icon('save') ?><?= h(t('Зберегти')) ?></button>
                <?php if ($a['id']): ?><button name="do" value="delete" class="btn danger" data-confirm="<?= h(t('Видалити оголошення?')) ?>"><?= icon('trash') ?><?= h(t('Видалити')) ?></button><?php endif; ?>
            </div>
        </form>
    <?php endforeach;
    render_page_end();
}

function settings_schema(): array {
    return [
        t('Реєстрація') => [
            'registration_open' => [t('Приймати нові заявки'), 'bool'],
            'apply_per_ip_per_day' => [t('Заявок з однієї IP на добу'), 'int'],
            'random_ttl_days' => [t('Автовидалення випадкових реєстрацій через (днів)'), 'int'],
            'rejected_ttl_days' => [t('Автовидалення відхилених заявок через (днів)'), 'int'],
            'delete_photo_on_activation' => [t('Видаляти фото документа після активації доступу'), 'bool'],
        ],
        t('Нова пошта (куди надсилати ключі)') => [
            'np_city' => [t('Місто'), 'text'],
            'np_branch' => [t('Відділення / поштомат №'), 'text'],
            'np_recipient' => [t('Отримувач (ПІБ)'), 'text'],
            'np_phone' => [t('Телефон отримувача'), 'text'],
            'key_instructions' => [t('Вимоги до ключа (бачить заявник після схвалення)'), 'textarea'],
        ],
        t('Сесії') => [
            'session_idle_min' => [t('Призупиняти сесію після бездіяльності (хв)'), 'int'],
            'reauth_window_min' => [t('Час на повторний вхід, поки тривають завантаження (хв)'), 'int'],
            'session_absolute_h' => [t('Максимальна тривалість сесії (год)'), 'int'],
            'heartbeat_grace_s' => [t('Завершувати сесію, якщо сторінку закрито понад (с)'), 'int'],
            'logout_on_leave' => [t('Виходити одразу, коли користувач залишає сайт'), 'bool'],
            'leave_grace_s' => [t('…через (с), якщо не повернувся'), 'int'],
            'download_grace_s' => [t('Переривати завантаження, якщо немає сигналу від сторінки (с)'), 'int'],
        ],
        t('Безпека') => [
            'uv_required' => [t('Вимагати PIN-код FIDO-ключа'), 'bool'],
            'login_max_attempts' => [t('Невдалих спроб входу до бану (за 15 хв)'), 'int'],
            'ban_minutes' => [t('Тривалість автоматичного бану (хв)'), 'int'],
            'max_upload_mb' => [t('Максимальний розмір файлу (МБ)'), 'int'],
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
                // Текст за замовчуванням не фіксуємо — він показується мовою читача
                if ($k === 'key_instructions' && setting_raw($k) === '' && str_replace("\r", '', $v) === setting($k)) $v = '';
                setting_set($k, $v);
            }
        }
        audit('settings_save');
        flash(t('Налаштування збережено.'));
        redirect(url('admin/settings'));
    }
    render_page_start(t('Налаштування'), 'admin/settings');
    page_header(t('Налаштування'), 'sliders', '', '<a class="btn" href="' . h(url('admin/security')) . '">' . icon('lock') . h(t('Пароль і 2FA')) . '</a>');
    echo '<form method="post" class="settings">' . csrf_field();
    foreach (settings_schema() as $title => $group) {
        echo '<div class="card"><h2>' . h($title) . '</h2><div class="grid2">';
        foreach ($group as $k => [$label, $type]) {
            $v = setting($k);
            if ($type === 'bool') echo '<label class="check span2"><input type="checkbox" name="' . h($k) . '" value="1"' . ($v === '1' ? ' checked' : '') . '> ' . h($label) . '</label>';
            elseif ($type === 'textarea') echo '<label class="span2">' . h($label) . '<textarea name="' . h($k) . '" rows="3">' . h($v) . '</textarea></label>';
            else echo '<label>' . h($label) . '<input type="' . ($type === 'int' ? 'number' : 'text') . '" name="' . h($k) . '" value="' . h($v) . '"></label>';
        }
        echo '</div></div>';
    }
    echo '<div class="sticky-save"><button class="btn primary lg">' . icon('save') . h(t('Зберегти налаштування')) . '</button></div></form>';
    echo '<div class="card"><h2>' . h(t('Адреса входу адміністратора')) . '</h2><p class="sub">' . h(t('Збережіть її в надійному місці. Інші адреси входу для адміністратора не працюють.')) . '</p><p class="code-big small" data-copy>' . h(base_url() . substr(url('adm-' . cfg('admin_slug')), strlen(base_path()))) . '</p></div>';
    render_page_end();
}

function page_admin_security(): void {
    $u = admin_guard();
    $newCodes = null;
    $newSecret = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['totp_confirm'])) {
        $c = challenge_take('totp_reset');
        $sec = $c && (int)$c['user_id'] === (int)$u['id'] ? $c['challenge_bin'] : null;
        $st = $sec ? totp_verify($sec, post('new_code')) : null;
        if ($st !== null) {
            q('UPDATE users SET totp_secret_enc = ?, totp_last_step = ? WHERE id = ?', [enc_str($sec, 'totp'), $st, $u['id']]);
            audit('admin_totp_reset');
            flash(t('Новий секрет 2FA активовано. Старий запис у додатку можна видалити.'));
        } else {
            flash(t('Код не підійшов або час вийшов. 2FA не змінено.'), 'err');
        }
        redirect(url('admin/security'));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $secret = dec_str($u['totp_secret_enc'], 'totp');
        $step = $secret ? totp_verify($secret, post('code'), (int)$u['totp_last_step']) : null;
        if ($step === null || !password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            audit('admin_security_fail', post('do'));
            flash(t('Невірний поточний пароль або код 2FA.'), 'err');
            redirect(url('admin/security'));
        }
        q('UPDATE users SET totp_last_step = ? WHERE id = ?', [$step, $u['id']]);
        switch (post('do')) {
            case 'password':
                $p1 = (string)($_POST['new_password'] ?? '');
                if (mb_strlen($p1) < 12 || $p1 !== ($_POST['new_password2'] ?? '')) {
                    flash(t('Новий пароль: щонайменше 12 символів, обидва поля мають збігатися.'), 'err');
                    break;
                }
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $u['id']]);
                q('UPDATE sessions SET revoked = 1 WHERE user_id = ? AND id != ?', [$u['id'], current_session()['id']]);
                audit('admin_password_change');
                flash(t('Пароль змінено. Інші сесії адміністратора завершено.'));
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
        if (!$newCodes && !$newSecret) redirect(url('admin/security'));
    }
    render_page_start(t('Безпека адміністратора'), 'admin/settings');
    echo back_link('admin/settings', [], t('Налаштування'));
    page_header(t('Пароль і 2FA'), 'lock');
    if ($newCodes) {
        echo '<div class="card"><div class="flash flash-warn">' . icon('alert') . '<span>' . h(t('Нові резервні коди (старі більше не діють). Збережіть їх офлайн — вони показуються один раз:')) . '</span></div><pre class="codes">' . h(implode("\n", $newCodes)) . '</pre></div>';
    }
    if ($newSecret) {
        $uri = totp_uri($newSecret, $u['login'], cfg('site_name', 'FDSK'));
        echo '<div class="card"><h2>' . h(t('Новий секрет 2FA')) . '</h2><p class="sub">' . h(t('Відскануйте новий QR-код і введіть код для підтвердження. Доки не підтвердите, діє старий.')) . '</p>';
        echo '<div class="qr" data-qr="' . h($uri) . '"></div><p class="mono">' . h(trim(chunk_split($newSecret, 4, ' '))) . '</p>';
        echo '<form method="post" action="' . h(url('admin/security', ['totp_confirm' => 1])) . '" class="inline">' . csrf_field()
            . '<label>' . h(t('Код з нового запису в додатку')) . '<input type="text" name="new_code" required inputmode="numeric" maxlength="6" class="mono otp"></label><button class="btn primary">' . icon('check') . h(t('Підтвердити')) . '</button></form></div>';
    }
    ?>
    <div class="cols">
        <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="password">
            <h2><?= h(t('Змінити пароль')) ?></h2>
            <label><?= h(t('Поточний пароль')) ?><input type="password" name="password" required autocomplete="current-password"></label>
            <label><?= h(t('Код 2FA')) ?><input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="mono otp"></label>
            <label><?= h(t('Новий пароль (від 12 символів)')) ?><input type="password" name="new_password" required minlength="12" autocomplete="new-password"></label>
            <label><?= h(t('Повторіть новий пароль')) ?><input type="password" name="new_password2" required minlength="12" autocomplete="new-password"></label>
            <button class="btn primary"><?= icon('save') ?><?= h(t('Змінити пароль')) ?></button>
        </form>
        <form method="post" class="card"><?= csrf_field() ?>
            <h2><?= h(t('Перевипустити 2FA або резервні коди')) ?></h2>
            <label><?= h(t('Поточний пароль')) ?><input type="password" name="password" required autocomplete="current-password"></label>
            <label><?= h(t('Код 2FA')) ?><input type="text" name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="mono otp"></label>
            <div class="btns"><button name="do" value="totp" class="btn"><?= icon('smartphone') ?><?= h(t('Новий секрет 2FA')) ?></button><button name="do" value="recovery" class="btn"><?= icon('refresh') ?><?= h(t('Нові резервні коди')) ?></button></div>
            <p class="sub"><?= h(t('Залишилось резервних кодів: {0}', count(json_decode($u['recovery_codes'] ?? '[]', true) ?: []))) ?></p>
        </form>
    </div>
    <?php
    render_page_end(['qrcode.js']);
}
