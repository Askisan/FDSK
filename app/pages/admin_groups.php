<?php
defined('FDSK') || exit;

require_once __DIR__ . '/admin.php';

function color_field(string $current): string {
    $current = valid_color($current) ?? ROLE_PALETTE[0];
    $inPalette = in_array($current, ROLE_PALETTE, true);
    $o = '<label>' . h(t('Колір')) . '</label><div class="swatches">';
    foreach (ROLE_PALETTE as $i => $c) {
        $o .= '<label class="sw-' . $i . '" title="' . h($c) . '"><input type="radio" name="color" value="' . h($c) . '"' . ($c === $current ? ' checked' : '') . '><span></span></label>';
    }
    $o .= '<label class="custom-color"><input type="radio" name="color" value="custom"' . ($inPalette ? '' : ' checked') . '> ' . h(t('свій:')) . ' <input type="color" name="custom_color" value="' . h($current) . '"></label></div>';
    return $o;
}

function posted_color(): string {
    $c = post('color') === 'custom' ? post('custom_color') : post('color');
    return valid_color($c) ?? ROLE_PALETTE[0];
}

function page_admin_groups(): void {
    admin_guard();
    $groups = groups_all();
    $folders = array_column(q("SELECT ref_id, COUNT(*) AS n FROM folder_access WHERE kind = 'group' GROUP BY ref_id")->fetchAll(), 'n', 'ref_id');
    $next = ROLE_PALETTE[count($groups) % count(ROLE_PALETTE)];
    render_page_start(t('Ролі'), 'admin/groups');
    page_header(t('Ролі'), 'tag', h(t('Групи користувачів, як ролі в Discord: людині можна видати кілька ролей, а доступ до папок — видавати ролям.')));
    ?>
    <div class="cols">
        <div class="card">
            <h2><?= h(t('Усі ролі')) ?></h2>
            <?php if (!$groups): ?><?= empty_state('tag', t('Ролей ще немає. Створіть першу.')) ?><?php endif; ?>
            <?php foreach ($groups as $g): ?>
                <a class="role-row g-<?= (int)$g['id'] ?>" href="<?= h(url('admin/group', ['id' => $g['id']])) ?>">
                    <span class="swatch"><?= icon('tag') ?></span>
                    <span class="grow"><?= role_chip($g) ?><small><?= h($g['description'] !== '' ? $g['description'] : '—') ?></small></span>
                    <span class="muted small nowrap"><?= h(t('{0} учасн. · {1} папок', (int)$g['members'], (int)($folders[$g['id']] ?? 0))) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <form method="post" action="<?= h(url('admin/group/action')) ?>" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="create">
            <h2><?= icon('plus') ?><?= h(t('Нова роль')) ?></h2>
            <label><?= h(t('Назва')) ?><input type="text" name="name" required maxlength="40" placeholder="<?= h(t('Напр.: Штаб, Зв’язок, 2 рота')) ?>"></label>
            <?= color_field($next) ?>
            <label><?= h(t('Опис (необов’язково)')) ?><input type="text" name="description" maxlength="200"></label>
            <button class="btn primary"><?= icon('plus') ?><?= h(t('Створити роль')) ?></button>
        </form>
    </div>
    <?php
    render_page_end();
}

function page_admin_group(): void {
    admin_guard();
    $g = group_by_id((int)($_GET['id'] ?? 0));
    if (!$g) error_page(404, t('Роль не знайдено.'));
    $gid = (int)$g['id'];
    $members = q("SELECT u.* FROM users u JOIN user_groups ug ON ug.user_id = u.id WHERE ug.group_id = ? ORDER BY u.login", [$gid])->fetchAll();
    $others = array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role IN ('user','moderator') AND id NOT IN (SELECT user_id FROM user_groups WHERE group_id = ?) ORDER BY login", [$gid])->fetchAll(), 'l', 'id');
    $folders = q("SELECT f.* FROM folders f JOIN folder_access a ON a.folder_id = f.id WHERE a.kind = 'group' AND a.ref_id = ? ORDER BY f.name", [$gid])->fetchAll();
    $otherFolders = array_column(q("SELECT id, name FROM folders WHERE id NOT IN (SELECT folder_id FROM folder_access WHERE kind = 'group' AND ref_id = ?) ORDER BY name", [$gid])->fetchAll(), 'name', 'id');
    $form = fn(string $do, string $inner, string $cls = 'inline') => '<form method="post" action="' . h(url('admin/group/action')) . '" class="' . $cls . '">' . csrf_field()
        . '<input type="hidden" name="id" value="' . $gid . '"><input type="hidden" name="do" value="' . h($do) . '">' . $inner . '</form>';
    render_page_start($g['name'], 'admin/groups');
    echo back_link('admin/groups', [], t('Ролі'));
    page_header($g['name'], 'tag', role_chip($g) . ($g['description'] !== '' ? ' · ' . h($g['description']) : ''));
    ?>
    <div class="cols">
        <div class="card">
            <h2><?= icon('users') ?><?= h(t('Учасники ({0})', count($members))) ?></h2>
            <?php if (!$members): ?><p class="muted"><?= h(t('У цій ролі ще нікого немає.')) ?></p><?php endif; ?>
            <?php foreach ($members as $m): ?>
                <div class="row-line"><b><a href="<?= h(url('admin/user', ['id' => $m['id']])) ?>"><?= h($m['login']) ?></a></b><span class="grow"><?= h($m['display_name']) ?></span>
                    <?= $form('remove_member', '<input type="hidden" name="user_id" value="' . (int)$m['id'] . '"><button class="btn small">' . icon('x') . h(t('Прибрати')) . '</button>') ?></div>
            <?php endforeach; ?>
            <?php if ($others): ?>
                <hr>
                <?= $form('add_members', '<label class="grow">' . h(t('Додати людей (Ctrl/Shift — кілька)')) . '<select name="user_ids[]" multiple size="' . min(8, max(3, count($others))) . '">' . select_options($others, '') . '</select></label><button class="btn primary">' . icon('plus') . h(t('Додати')) . '</button>') ?>
            <?php endif; ?>
        </div>
        <div>
            <div class="card">
                <h2><?= icon('folder') ?><?= h(t('Папки, доступні ролі')) ?></h2>
                <?php if (!$folders): ?><p class="muted"><?= h(t('Жодної папки.')) ?></p><?php endif; ?>
                <?php foreach ($folders as $f): ?>
                    <div class="row-line"><?= icon('folder') ?><a class="grow" href="<?= h(url('admin/folder', ['id' => $f['id']])) ?>"><?= h($f['name']) ?></a>
                        <?= $form('remove_folder', '<input type="hidden" name="folder_id" value="' . (int)$f['id'] . '"><button class="btn small">' . icon('x') . '</button>') ?></div>
                <?php endforeach; ?>
                <?php if ($otherFolders): ?>
                    <?= $form('add_folder', '<label class="grow">' . h(t('Відкрити папку')) . '<select name="folder_id">' . select_options($otherFolders, '') . '</select></label><button class="btn">' . icon('plus') . '</button>') ?>
                <?php endif; ?>
            </div>
            <div class="card">
                <h2><?= icon('edit') ?><?= h(t('Параметри ролі')) ?></h2>
                <?= $form('update', '<label>' . h(t('Назва')) . '<input type="text" name="name" value="' . h($g['name']) . '" required maxlength="40"></label>'
                    . color_field($g['color'])
                    . '<label>' . h(t('Опис (необов’язково)')) . '<input type="text" name="description" value="' . h($g['description']) . '" maxlength="200"></label>'
                    . '<label>' . h(t('Порядок у списку')) . '<input type="number" name="position" value="' . (int)$g['position'] . '"></label>'
                    . '<button class="btn primary">' . icon('save') . h(t('Зберегти')) . '</button>', '') ?>
                <hr>
                <?= $form('delete', '<button class="btn danger" data-confirm="' . h(t('Видалити роль? Люди залишаться, але втратять доступ до папок цієї ролі.')) . '">' . icon('trash') . h(t('Видалити роль')) . '</button>', '') ?>
            </div>
        </div>
    </div>
    <?php
    render_page_end();
}

function action_admin_group(): void {
    admin_guard();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('admin/groups'));
    $do = post('do');
    if ($do === 'create') {
        $name = mb_substr(post('name'), 0, 40);
        if ($name === '' || qv('SELECT COUNT(*) FROM groups WHERE name = ?', [$name])) {
            flash($name === '' ? t('Вкажіть назву ролі.') : t('Роль з такою назвою вже існує.'), 'err');
            redirect(url('admin/groups'));
        }
        q('INSERT INTO groups(name, color, description, position, created_at) VALUES(?,?,?,?,?)', [
            $name, posted_color(), mb_substr(post('description'), 0, 200), (int)qv('SELECT COALESCE(MAX(position), 0) + 1 FROM groups'), time(),
        ]);
        $id = (int)db()->lastInsertId();
        audit('group_create', $name);
        flash(t('Роль «{0}» створено. Додайте до неї людей і папки.', $name));
        redirect(url('admin/group', ['id' => $id]));
    }
    $g = q1('SELECT * FROM groups WHERE id = ?', [(int)post('id')]);
    if (!$g) error_page(404, t('Роль не знайдено.'));
    $gid = (int)$g['id'];
    switch ($do) {
        case 'update':
            $name = mb_substr(post('name'), 0, 40) ?: $g['name'];
            if (qv('SELECT COUNT(*) FROM groups WHERE name = ? AND id != ?', [$name, $gid])) { flash(t('Роль з такою назвою вже існує.'), 'err'); break; }
            q('UPDATE groups SET name = ?, color = ?, description = ?, position = ? WHERE id = ?', [$name, posted_color(), mb_substr(post('description'), 0, 200), (int)post('position'), $gid]);
            audit('group_update', $name);
            flash(t('Збережено.'));
            break;
        case 'add_members':
            $ids = is_array($_POST['user_ids'] ?? null) ? array_map('intval', $_POST['user_ids']) : [];
            $n = 0;
            foreach ($ids as $uid) {
                if (qv("SELECT COUNT(*) FROM users WHERE id = ? AND role != 'admin'", [$uid])) {
                    q('INSERT OR IGNORE INTO user_groups(user_id, group_id) VALUES(?, ?)', [$uid, $gid]);
                    $n++;
                }
            }
            audit('group_members_add', $g['name'] . ': +' . $n);
            flash(t('Додано людей: {0}.', $n));
            break;
        case 'remove_member':
            $u = q1('SELECT login FROM users WHERE id = ?', [(int)post('user_id')]);
            q('DELETE FROM user_groups WHERE user_id = ? AND group_id = ?', [(int)post('user_id'), $gid]);
            audit('group_member_remove', $g['name'] . ': ' . ($u['login'] ?? ''));
            flash(t('Прибрано з ролі.'));
            break;
        case 'add_folder':
        case 'remove_folder':
            $f = q1('SELECT * FROM folders WHERE id = ?', [(int)post('folder_id')]);
            if (!$f) break;
            if ($do === 'add_folder') q("INSERT OR IGNORE INTO folder_access(folder_id, kind, ref_id) VALUES(?, 'group', ?)", [$f['id'], $gid]);
            else q("DELETE FROM folder_access WHERE folder_id = ? AND kind = 'group' AND ref_id = ?", [$f['id'], $gid]);
            audit('folder_acl_' . ($do === 'add_folder' ? 'add' : 'remove'), $f['name'] . ': ' . $g['name']);
            flash(t('Права оновлено.'));
            break;
        case 'delete':
            q("DELETE FROM folder_access WHERE kind = 'group' AND ref_id = ?", [$gid]);
            q('DELETE FROM groups WHERE id = ?', [$gid]);
            audit('group_delete', $g['name']);
            flash(t('Роль видалено.'));
            redirect(url('admin/groups'));
    }
    redirect(url('admin/group', ['id' => $gid]));
}

/** CSS з кольорами ролей. */
function action_roles_css(): void {
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: private, max-age=86400');
    header_remove('Pragma');
    echo groups_css();
    exit;
}
