<?php
defined('FDSK') || exit;

// Сторінки, спільні для модератора (лише своя команда) та адміністратора (усе).

function app_badge(string $status): string {
    return '<span class="badge st-' . h($status) . '">' . h(app_status_label($status)) . '</span>';
}

function apps_table(array $apps): void {
    if (!$apps) { echo empty_state('inbox', t('Заявок немає.')); return; }
    echo '<div class="table-wrap"><table class="tbl"><thead><tr><th>#</th><th>' . h(t('ПІБ')) . '</th><th>' . h(t('Частина')) . '</th><th>' . h(t('Відповідальний')) . '</th><th>' . h(t('Статус')) . '</th><th>' . h(t('Подано')) . '</th><th></th></tr></thead><tbody>';
    foreach ($apps as $a) {
        $d = app_detail_data($a);
        $mod = $a['moderator_id'] ? q1('SELECT login, display_name FROM users WHERE id = ?', [$a['moderator_id']]) : null;
        echo '<tr' . ($a['is_random'] ? ' class="row-warn"' : '') . '><td class="muted">' . (int)$a['id'] . '</td><td><b>' . h($d['name'] ?? '?') . '</b></td><td>' . h($d['unit'] ?? '') . '</td><td>';
        if ($mod) echo h($mod['display_name'] ?: $mod['login']);
        else echo badge(t('випадкова реєстрація'), 'warn') . '<div class="small muted">' . h(($d['resp_name'] ?? '') . ' ' . ($d['resp_phone'] ?? '')) . '</div>';
        echo '</td><td>' . app_badge($a['status']);
        if ($a['is_random'] && $a['status'] === 'new') {
            $days = max(0, setting_int('random_ttl_days') - intdiv(time() - (int)$a['created_at'], 86400));
            echo '<div class="small muted">' . h(t('автовидалення через {0} дн.', $days)) . '</div>';
        }
        echo '</td><td class="nowrap">' . h(fmt_time((int)$a['created_at'])) . '</td>';
        echo '<td><a class="btn small" href="' . h(url('application', ['id' => $a['id']])) . '">' . h(t('Відкрити')) . '</a></td></tr>';
    }
    echo '</tbody></table></div>';
}

function page_mod_apps(): void {
    $u = require_login(['moderator']);
    session_touch(true);
    $apps = q('SELECT * FROM applications WHERE moderator_id = ? ORDER BY created_at DESC', [$u['id']])->fetchAll();
    render_page_start(t('Заявки команди'), 'team/apps');
    page_header(t('Заявки команди'), 'inbox', h(t('Тут з’являються заявки, у яких указано ваш номер телефону як відповідального.')));
    echo '<div class="card">';
    apps_table($apps);
    echo '</div>';
    render_page_end();
}

function load_app_for(array $u): array {
    $a = q1('SELECT * FROM applications WHERE id = ?', [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
    if (!$a || !app_visible_to($a, $u)) error_page(404, t('Заявку не знайдено.'));
    return $a;
}

function app_form_open(array $a, string $cls = ''): string {
    return '<form method="post" action="' . h(url('application/action')) . '" class="' . h($cls) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$a['id'] . '">';
}

function page_app(): void {
    $u = require_login(['admin', 'moderator']);
    session_touch(true);
    $a = load_app_for($u);
    $d = app_detail_data($a);
    $isAdmin = $u['role'] === 'admin';
    audit('app_view', '#' . $a['id']);
    render_page_start(t('Заявка #{0}', $a['id']), $isAdmin ? 'admin/apps' : 'team/apps');
    echo back_link($isAdmin ? 'admin/apps' : 'team/apps', [], t('До списку'));
    page_header(t('Заявка #{0}', $a['id']), 'inbox', app_badge($a['status']));
    $labels = [];
    foreach (apply_fields() as $k => [$label]) $labels[$k] = $label;
    ?>
    <?php if ($a['is_random']): ?><div class="flash flash-warn"><?= icon('alert') ?><span><?= h(t('Випадкова реєстрація: модератора з телефоном відповідального не знайдено. Буде видалена автоматично через {0} дн., якщо не призначити модератора.', max(0, setting_int('random_ttl_days') - intdiv(time() - (int)$a['created_at'], 86400)))) ?></span></div><?php endif; ?>
    <div class="cols">
        <div class="card">
            <h2><?= h(t('Дані заявника')) ?></h2>
            <dl class="kv">
                <?php foreach ($labels as $k => $label): ?>
                    <dt><?= h($label) ?></dt><dd><?= h(($d[$k] ?? '') !== '' ? $d[$k] : '—') ?></dd>
                <?php endforeach; ?>
                <dt><?= h(t('Подано')) ?></dt><dd><?= h(fmt_time((int)$a['created_at'])) ?> · IP <?= h($a['ip']) ?></dd>
                <dt><?= h(t('Повернення ключа')) ?></dt><dd><?= !empty($d['email']) ? h(t('на пошту {0}', $d['email'])) : h(t('дзвінок відповідальному: {0}', ($d['resp_name'] ?? '') . ' ' . ($d['resp_phone'] ?? ''))) ?></dd>
                <?php if ($a['ttn'] !== ''): ?><dt><?= h(t('ТТН')) ?></dt><dd class="mono"><?= h($a['ttn']) ?></dd><?php endif; ?>
                <?php if ($a['user_id']): $usr = q1('SELECT login FROM users WHERE id = ?', [$a['user_id']]); ?>
                    <dt><?= h(t('Користувач')) ?></dt><dd><?= $isAdmin ? '<a href="' . h(url('admin/user', ['id' => $a['user_id']])) . '">' . h($usr['login'] ?? '?') . '</a>' : h($usr['login'] ?? '?') ?></dd>
                <?php endif; ?>
            </dl>
        </div>
        <div class="card">
            <h2><?= h(t('Фото документа')) ?></h2>
            <?php if ($a['photo_file']): ?>
                <img class="idphoto" src="<?= h(url('application/photo', ['id' => $a['id']])) ?>" alt="">
            <?php else: ?><?= empty_state('file', t('Фото видалено.')) ?><?php endif; ?>
        </div>
    </div>

    <div class="card">
        <h2><?= h(t('Рішення')) ?></h2>
        <?= app_form_open($a) ?>
            <label><?= h(t('Коментар для заявника (видно на сторінці статусу)')) ?><textarea name="note" rows="3" maxlength="1000"><?= h($a['note']) ?></textarea></label>
            <div class="btns">
                <?php if (in_array($a['status'], ['new', 'rejected'], true)): ?><button name="do" value="approve" class="btn primary"><?= icon('check') ?><?= h(t('Схвалити')) ?></button><?php endif; ?>
                <?php if (!in_array($a['status'], ['rejected', 'done'], true)): ?><button name="do" value="reject" class="btn danger"><?= icon('x') ?><?= h(t('Відхилити')) ?></button><?php endif; ?>
                <button name="do" value="note" class="btn"><?= icon('message') ?><?= h(t('Зберегти коментар')) ?></button>
            </div>
        </form>
    </div>
    <?php if ($isAdmin): ?>
    <div class="card">
        <h2><?= h(t('Видача ключа')) ?></h2>
        <ol class="flow">
            <li class="<?= in_array($a['status'], ['approved', 'key_received', 'key_registered', 'key_sent', 'done'], true) ? 'done' : '' ?>"><?= icon('check') ?><span><?= h(t('Заявку схвалено')) ?></span></li>
            <li class="<?= in_array($a['status'], ['key_received', 'key_registered', 'key_sent', 'done'], true) ? 'done' : '' ?>"><?= icon('package') ?><span><?= h(t('Ключ отримано')) ?></span>
                <?php if ($a['status'] === 'approved'): ?><?= app_form_open($a, 'inline') ?><button name="do" value="key_received" class="btn small"><?= h(t('Позначити')) ?></button></form><?php endif; ?></li>
            <li class="<?= $a['user_id'] ? 'done' : '' ?>"><?= icon('key') ?><span><?= h(t('Користувача створено, ключ зареєстровано')) ?></span>
                <?php if (in_array($a['status'], ['approved', 'key_received'], true) && !$a['user_id']): ?><a class="btn small primary" href="<?= h(url('admin/user/new', ['app' => $a['id']])) ?>"><?= h(t('Створити')) ?></a><?php endif; ?></li>
            <li class="<?= in_array($a['status'], ['key_sent', 'done'], true) ? 'done' : '' ?>"><?= icon('truck') ?><span><?= h(t('Ключ відправлено')) ?></span>
                <?php if ($a['user_id'] && in_array($a['status'], ['key_registered', 'key_sent'], true)): ?>
                    <?= app_form_open($a, 'inline') ?><input type="text" name="ttn" value="<?= h($a['ttn']) ?>" maxlength="40" placeholder="<?= h(t('ТТН')) ?>"><button name="do" value="key_sent" class="btn small"><?= h(t('Зберегти')) ?></button></form>
                <?php endif; ?></li>
            <li class="<?= $a['status'] === 'done' ? 'done' : '' ?>"><?= icon('shieldcheck') ?><span><?= h(t('Перший вхід — доступ активовано')) ?></span></li>
        </ol>
        <hr>
        <?= app_form_open($a, 'inline') ?>
            <label><?= h(t('Модератор (відповідальний)')) ?><select name="moderator_id"><option value="0"><?= h(t('— не призначено —')) ?></option>
                <?= select_options(array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id'), $a['moderator_id']) ?></select></label>
            <button name="do" value="assign" class="btn"><?= h(t('Призначити')) ?></button>
        </form>
        <?= app_form_open($a) ?><input type="hidden" name="confirm" value="1">
            <button name="do" value="delete" class="btn danger" data-confirm="<?= h(t('Видалити заявку разом із фото?')) ?>"><?= icon('trash') ?><?= h(t('Видалити заявку')) ?></button></form>
    </div>
    <?php endif; ?>
    <?php
    render_page_end();
}

function action_app(): void {
    $u = require_login(['admin', 'moderator']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('files'));
    require_csrf();
    $a = load_app_for($u);
    $id = (int)$a['id'];
    $do = post('do');
    $isAdmin = $u['role'] === 'admin';
    $now = time();
    $note = mb_substr(post('note', $a['note']), 0, 1000);
    switch ($do) {
        case 'approve':
            q("UPDATE applications SET status = 'approved', note = ?, updated_at = ? WHERE id = ?", [$note, $now, $id]);
            flash(t('Заявку схвалено. Заявник побачить інструкції на сторінці статусу.'));
            break;
        case 'reject':
            q("UPDATE applications SET status = 'rejected', note = ?, updated_at = ? WHERE id = ?", [$note, $now, $id]);
            flash(t('Заявку відхилено.'));
            break;
        case 'note':
            q('UPDATE applications SET note = ?, updated_at = ? WHERE id = ?', [$note, $now, $id]);
            flash(t('Коментар збережено.'));
            break;
        case 'assign':
            if (!$isAdmin) break;
            $mid = (int)post('moderator_id');
            $mod = $mid ? q1("SELECT id FROM users WHERE id = ? AND role = 'moderator'", [$mid]) : null;
            q('UPDATE applications SET moderator_id = ?, is_random = ?, updated_at = ? WHERE id = ?', [$mod['id'] ?? null, $mod ? 0 : 1, $now, $id]);
            flash($mod ? t('Модератора призначено.') : t('Модератора знято — заявка позначена як випадкова.'));
            break;
        case 'key_received':
            if (!$isAdmin) break;
            q("UPDATE applications SET status = 'key_received', updated_at = ? WHERE id = ?", [$now, $id]);
            flash(t('Позначено: ключ отримано.'));
            break;
        case 'key_sent':
            if (!$isAdmin) break;
            q("UPDATE applications SET status = 'key_sent', ttn = ?, updated_at = ? WHERE id = ?", [mb_substr(post('ttn'), 0, 40), $now, $id]);
            flash(t('Позначено: ключ відправлено.'));
            break;
        case 'delete':
            if (!$isAdmin) break;
            app_delete($id);
            audit('app_delete', '#' . $id);
            flash(t('Заявку видалено.'));
            redirect(url('admin/apps'));
        default:
            redirect(url('application', ['id' => $id]));
    }
    audit('app_' . $do, '#' . $id);
    redirect(url('application', ['id' => $id]));
}

function action_app_photo(): void {
    $u = require_login(['admin', 'moderator']);
    $a = load_app_for($u);
    if (!$a['photo_file']) error_page(404, t('Фото видалено.'));
    $img = decrypt_blob(app_photo_path($a['photo_file']), 'photo:' . $a['photo_file']);
    if ($img === null) error_page(404, t('Фото пошкоджене.'));
    $info = getimagesizefromstring($img);
    header('Content-Type: ' . ($info['mime'] ?? 'application/octet-stream'));
    header('Content-Disposition: inline; filename="app-' . (int)$a['id'] . '.jpg"');
    header('Content-Length: ' . strlen($img));
    echo $img;
    exit;
}

// ---------- команда модератора ----------

function page_mod_users(): void {
    $u = require_login(['moderator']);
    session_touch(true);
    $users = q("SELECT * FROM users WHERE moderator_id = ? AND role = 'user' ORDER BY login", [$u['id']])->fetchAll();
    $gmap = user_groups_map(array_column($users, 'id'));
    render_page_start(t('Моя команда'), 'team/users');
    page_header(t('Моя команда'), 'users', h(t('Користувачів: {0}', count($users))));
    echo '<div class="card">';
    if (!$users) echo empty_state('users', t('У вашій команді ще немає користувачів.'));
    else {
        echo '<div class="table-wrap"><table class="tbl"><thead><tr><th>' . h(t('Логін')) . '</th><th>' . h(t('Ім’я')) . '</th><th>' . h(t('Ролі')) . '</th><th>' . h(t('Статус')) . '</th><th>' . h(t('Доступ до')) . '</th><th>' . h(t('Останній вхід')) . '</th><th></th></tr></thead><tbody>';
        foreach ($users as $usr) {
            $online = (int)qv('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND revoked = 0 AND superseded_by IS NULL AND last_heartbeat > ?', [$usr['id'], time() - setting_int('heartbeat_grace_s')]);
            echo '<tr><td><span class="dot ' . ($online ? 'on' : '') . '"></span><b>' . h($usr['login']) . '</b></td><td>' . h($usr['display_name']) . '</td><td>' . role_chips($gmap[(int)$usr['id']] ?? []) . '</td><td>' . badge(status_label($usr['status']), 'st-' . $usr['status']) . '</td>'
                . '<td>' . h(fmt_time($usr['access_until'] ? (int)$usr['access_until'] : null)) . '</td><td>' . h(fmt_time($usr['last_login_at'] ? (int)$usr['last_login_at'] : null)) . '</td>'
                . '<td class="nowrap"><form method="post" action="' . h(url('team/user-action')) . '" class="inline">' . csrf_field()
                . '<input type="hidden" name="id" value="' . (int)$usr['id'] . '">'
                . ($usr['status'] === 'active'
                    ? '<button name="do" value="block" class="btn small danger">' . icon('lock') . h(t('Заблокувати')) . '</button>'
                    : '<button name="do" value="unblock" class="btn small">' . icon('unlock') . h(t('Розблокувати')) . '</button>')
                . '<button name="do" value="kick" class="btn small">' . icon('power') . h(t('Завершити сесії')) . '</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
    render_page_end();
}

function action_mod_user(): void {
    $u = require_login(['moderator']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('team/users'));
    require_csrf();
    $usr = q1("SELECT * FROM users WHERE id = ? AND moderator_id = ? AND role = 'user'", [(int)post('id'), $u['id']]);
    if (!$usr) error_page(404, t('Користувача не знайдено.'));
    switch (post('do')) {
        case 'block':
            q("UPDATE users SET status = 'blocked' WHERE id = ?", [$usr['id']]);
            sessions_revoke_user((int)$usr['id']);
            audit('user_block', $usr['login']);
            flash(t('Користувача заблоковано, усі його сесії завершено.'));
            break;
        case 'unblock':
            if ($usr['status'] === 'blocked') {
                q("UPDATE users SET status = 'active' WHERE id = ?", [$usr['id']]);
                audit('user_unblock', $usr['login']);
                flash(t('Користувача розблоковано.'));
            }
            break;
        case 'kick':
            sessions_revoke_user((int)$usr['id']);
            audit('user_kick', $usr['login']);
            flash(t('Сесії користувача завершено.'));
            break;
    }
    redirect(url('team/users'));
}
