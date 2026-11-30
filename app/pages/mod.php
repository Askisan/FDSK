<?php
defined('FDSK') || exit;

// Сторінки, спільні для модератора (лише своя команда) та адміністратора (усе).

function apps_table(array $apps, bool $showMod): void {
    if (!$apps) { echo '<p class="muted">Заявок немає.</p>'; return; }
    echo '<table class="tbl"><thead><tr><th>#</th><th>ПІБ</th><th>Частина</th><th>Відповідальний</th><th>Статус</th><th>Подано</th><th></th></tr></thead><tbody>';
    foreach ($apps as $a) {
        $d = app_detail_data($a);
        $mod = $a['moderator_id'] ? q1('SELECT login, display_name FROM users WHERE id = ?', [$a['moderator_id']]) : null;
        $cls = $a['is_random'] ? ' class="row-warn"' : '';
        echo '<tr' . $cls . '><td>' . (int)$a['id'] . '</td><td>' . h($d['name'] ?? '?') . '</td><td>' . h($d['unit'] ?? '') . '</td><td>';
        if ($mod) echo h($mod['display_name'] ?: $mod['login']);
        else echo '<span class="badge warn">випадкова реєстрація</span><div class="small muted">' . h(($d['resp_name'] ?? '') . ' ' . ($d['resp_phone'] ?? '')) . '</div>';
        $left = '';
        if ($a['is_random'] && $a['status'] === 'new') {
            $days = max(0, setting_int('random_ttl_days') - intdiv(time() - (int)$a['created_at'], 86400));
            $left = '<div class="small muted">автовидалення через ' . $days . ' дн.</div>';
        }
        echo '</td><td><span class="badge st-' . h($a['status']) . '">' . h(app_status_label($a['status'])) . '</span>' . $left . '</td><td>' . h(fmt_time((int)$a['created_at'])) . '</td>';
        echo '<td><a class="btn small" href="' . h(url('app', ['id' => $a['id']])) . '">Відкрити</a></td></tr>';
    }
    echo '</tbody></table>';
}

function page_mod_apps(): void {
    $u = require_login(['moderator']);
    session_touch(true);
    $apps = q('SELECT * FROM applications WHERE moderator_id = ? ORDER BY created_at DESC', [$u['id']])->fetchAll();
    render_page_start('Заявки команди', 'mod_apps');
    echo '<div class="card"><h1>📋 Заявки моєї команди</h1>';
    echo '<p class="muted">Тут з’являються заявки, у яких указано ваш номер телефону як відповідального.</p>';
    apps_table($apps, false);
    echo '</div>';
    render_page_end();
}

function load_app_for(array $u): array {
    $a = q1('SELECT * FROM applications WHERE id = ?', [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
    if (!$a || !app_visible_to($a, $u)) error_page(404, 'Заявку не знайдено.');
    return $a;
}

function page_app(): void {
    $u = require_login(['admin', 'moderator']);
    session_touch(true);
    $a = load_app_for($u);
    $d = app_detail_data($a);
    $isAdmin = $u['role'] === 'admin';
    audit('app_view', 'Заявка #' . $a['id']);
    render_page_start('Заявка #' . $a['id'], $isAdmin ? 'admin_apps' : 'mod_apps');
    $labels = apply_labels();
    ?>
    <div class="card">
        <p><a href="<?= h(url($isAdmin ? 'admin_apps' : 'mod_apps')) ?>">← До списку</a></p>
        <h1>Заявка #<?= (int)$a['id'] ?> <span class="badge st-<?= h($a['status']) ?>"><?= h(app_status_label($a['status'])) ?></span></h1>
        <?php if ($a['is_random']): ?><div class="flash flash-warn">⚠️ Випадкова реєстрація: модератора з телефоном відповідального не знайдено. Буде видалена автоматично через <?= max(0, setting_int('random_ttl_days') - intdiv(time() - (int)$a['created_at'], 86400)) ?> дн., якщо не призначити модератора.</div><?php endif; ?>
        <div class="cols">
            <dl class="kv">
                <?php foreach ($labels as $k => $label): ?>
                    <dt><?= h($label) ?></dt><dd><?= h($d[$k] ?? '') ?: '—' ?></dd>
                <?php endforeach; ?>
                <dt>Подано</dt><dd><?= h(fmt_time((int)$a['created_at'])) ?> з IP <?= h($a['ip']) ?></dd>
                <dt>Повернення ключа</dt><dd><?= !empty($d['email']) ? 'на пошту ' . h($d['email']) : 'дзвінок відповідальному: ' . h(($d['resp_name'] ?? '') . ' ' . ($d['resp_phone'] ?? '')) ?></dd>
                <?php if ($a['ttn'] !== ''): ?><dt>ТТН</dt><dd><?= h($a['ttn']) ?></dd><?php endif; ?>
                <?php if ($a['user_id']): $usr = q1('SELECT login FROM users WHERE id = ?', [$a['user_id']]); ?><dt>Користувач</dt><dd><?= $isAdmin ? '<a href="' . h(url('admin_user', ['id' => $a['user_id']])) . '">' . h($usr['login'] ?? '?') . '</a>' : h($usr['login'] ?? '?') ?></dd><?php endif; ?>
            </dl>
            <div>
                <?php if ($a['photo_file']): ?>
                    <img class="idphoto" src="<?= h(url('app_photo', ['id' => $a['id']])) ?>" alt="Фото документа">
                <?php else: ?><p class="muted">Фото видалено.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Дії</h2>
        <form method="post" action="<?= h(url('app_action')) ?>" class="stack">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <label>Коментар для заявника (видно на сторінці статусу)<textarea name="note" rows="3" maxlength="1000"><?= h($a['note']) ?></textarea></label>
            <div class="btns">
                <?php if (in_array($a['status'], ['new', 'rejected'], true)): ?>
                    <button name="do" value="approve" class="btn primary">✅ Схвалити</button>
                <?php endif; ?>
                <?php if ($a['status'] !== 'rejected' && $a['status'] !== 'done'): ?>
                    <button name="do" value="reject" class="btn danger">❌ Відхилити</button>
                <?php endif; ?>
                <button name="do" value="note" class="btn">💬 Зберегти коментар</button>
            </div>
        </form>
        <?php if ($isAdmin): ?>
            <hr>
            <form method="post" action="<?= h(url('app_action')) ?>" class="inline">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <label>Модератор (відповідальний)
                    <select name="moderator_id"><option value="0">— не призначено —</option>
                        <?= select_options(array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id'), $a['moderator_id']) ?>
                    </select></label>
                <button name="do" value="assign" class="btn">Призначити</button>
            </form>
            <div class="btns">
                <?php if ($a['status'] === 'approved'): ?>
                    <form method="post" action="<?= h(url('app_action')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="do" value="key_received" class="btn">📦 Ключ отримано</button></form>
                <?php endif; ?>
                <?php if (in_array($a['status'], ['approved', 'key_received'], true) && !$a['user_id']): ?>
                    <a class="btn primary" href="<?= h(url('admin_user_new', ['app' => $a['id']])) ?>">👤 Створити користувача і зареєструвати ключ</a>
                <?php endif; ?>
                <?php if ($a['user_id'] && in_array($a['status'], ['key_registered', 'key_sent'], true)): ?>
                    <form method="post" action="<?= h(url('app_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                        <label>ТТН повернення<input type="text" name="ttn" value="<?= h($a['ttn']) ?>" maxlength="40"></label>
                        <button name="do" value="key_sent" class="btn">🚚 Ключ відправлено</button></form>
                <?php endif; ?>
                <form method="post" action="<?= h(url('app_action')) ?>" data-confirm="Видалити заявку разом із фото?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="do" value="delete" class="btn danger">🗑 Видалити заявку</button></form>
            </div>
        <?php endif; ?>
    </div>
    <?php
    render_page_end();
}

function apply_labels(): array {
    $out = [];
    foreach (apply_fields() as $k => [$label]) $out[$k] = $label;
    return $out;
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
            flash('Заявку схвалено. Заявник побачить інструкції на сторінці статусу.');
            break;
        case 'reject':
            q("UPDATE applications SET status = 'rejected', note = ?, updated_at = ? WHERE id = ?", [$note, $now, $id]);
            flash('Заявку відхилено.');
            break;
        case 'note':
            q('UPDATE applications SET note = ?, updated_at = ? WHERE id = ?', [$note, $now, $id]);
            flash('Коментар збережено.');
            break;
        case 'assign':
            if (!$isAdmin) break;
            $mid = (int)post('moderator_id');
            $mod = $mid ? q1("SELECT id FROM users WHERE id = ? AND role = 'moderator'", [$mid]) : null;
            q('UPDATE applications SET moderator_id = ?, is_random = ?, updated_at = ? WHERE id = ?', [$mod['id'] ?? null, $mod ? 0 : 1, $now, $id]);
            flash($mod ? 'Модератора призначено.' : 'Модератора знято — заявка позначена як випадкова.');
            break;
        case 'key_received':
            if (!$isAdmin) break;
            q("UPDATE applications SET status = 'key_received', updated_at = ? WHERE id = ?", [$now, $id]);
            flash('Позначено: ключ отримано.');
            break;
        case 'key_sent':
            if (!$isAdmin) break;
            q("UPDATE applications SET status = 'key_sent', ttn = ?, updated_at = ? WHERE id = ?", [mb_substr(post('ttn'), 0, 40), $now, $id]);
            flash('Позначено: ключ відправлено.');
            break;
        case 'delete':
            if (!$isAdmin) break;
            app_delete($id);
            audit('app_' . $do, 'Заявка #' . $id);
            flash('Заявку видалено.');
            redirect(url('admin_apps'));
        default:
            redirect(url('app', ['id' => $id]));
    }
    audit('app_' . $do, 'Заявка #' . $id);
    redirect(url('app', ['id' => $id]));
}

function action_app_photo(): void {
    $u = require_login(['admin', 'moderator']);
    $a = load_app_for($u);
    if (!$a['photo_file']) error_page(404, 'Фото немає.');
    $img = decrypt_blob(app_photo_path($a['photo_file']), 'photo:' . $a['photo_file']);
    if ($img === null) error_page(404, 'Фото пошкоджене.');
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
    render_page_start('Моя команда', 'mod_users');
    echo '<div class="card"><h1>👥 Моя команда</h1>';
    if (!$users) echo '<p class="muted">У вашій команді ще немає користувачів.</p>';
    else {
        echo '<table class="tbl"><thead><tr><th>Логін</th><th>Ім’я</th><th>Статус</th><th>Доступ до</th><th>Останній вхід</th><th>Онлайн</th><th></th></tr></thead><tbody>';
        foreach ($users as $usr) {
            $online = (int)qv('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND revoked = 0 AND last_heartbeat > ?', [$usr['id'], time() - setting_int('heartbeat_grace_s')]);
            echo '<tr><td>' . h($usr['login']) . '</td><td>' . h($usr['display_name']) . '</td><td>' . h(status_label($usr['status'])) . '</td>'
                . '<td>' . h(fmt_time($usr['access_until'] ? (int)$usr['access_until'] : null)) . '</td><td>' . h(fmt_time($usr['last_login_at'] ? (int)$usr['last_login_at'] : null)) . '</td>'
                . '<td>' . ($online ? '🟢' : '⚪') . '</td><td><form method="post" action="' . h(url('mod_user_action')) . '" class="inline">' . csrf_field()
                . '<input type="hidden" name="id" value="' . (int)$usr['id'] . '">'
                . ($usr['status'] === 'active'
                    ? '<button name="do" value="block" class="btn small danger">Заблокувати</button>'
                    : '<button name="do" value="unblock" class="btn small">Розблокувати</button>')
                . ' <button name="do" value="kick" class="btn small">Завершити сесії</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
    render_page_end();
}

function action_mod_user(): void {
    $u = require_login(['moderator']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('mod_users'));
    require_csrf();
    $usr = q1("SELECT * FROM users WHERE id = ? AND moderator_id = ? AND role = 'user'", [(int)post('id'), $u['id']]);
    if (!$usr) error_page(404, 'Користувача не знайдено.');
    switch (post('do')) {
        case 'block':
            q("UPDATE users SET status = 'blocked' WHERE id = ?", [$usr['id']]);
            sessions_revoke_user((int)$usr['id']);
            audit('user_block', $usr['login']);
            flash('Користувача заблоковано, усі його сесії завершено.');
            break;
        case 'unblock':
            if ($usr['status'] === 'blocked') {
                q("UPDATE users SET status = 'active' WHERE id = ?", [$usr['id']]);
                audit('user_unblock', $usr['login']);
                flash('Користувача розблоковано.');
            }
            break;
        case 'kick':
            sessions_revoke_user((int)$usr['id']);
            audit('user_kick', $usr['login']);
            flash('Сесії користувача завершено.');
            break;
    }
    redirect(url('mod_users'));
}
