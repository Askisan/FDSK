<?php
defined('FDSK') || exit;

require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/files.php';

function page_admin_folders(): void {
    admin_guard();
    $folders = q('SELECT f.*, (SELECT COUNT(*) FROM files x WHERE x.folder_id = f.id) AS n, (SELECT COALESCE(SUM(size),0) FROM files x WHERE x.folder_id = f.id) AS sz FROM folders f ORDER BY name')->fetchAll();
    render_page_start(t('Папки та права'), 'admin/folders');
    page_header(t('Папки та права доступу'), 'folder', h(t('Усього: {0}', fmt_size(storage_usage()))));
    ?>
    <div class="card">
        <form method="post" action="<?= h(url('admin/folder/action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="create">
            <label class="grow"><?= h(t('Нова папка')) ?><input type="text" name="name" required maxlength="100"></label>
            <button class="btn primary"><?= icon('plus') ?><?= h(t('Створити')) ?></button>
        </form>
    </div>
    <?php if (!$folders): ?><div class="card"><?= empty_state('folder', t('Папок ще немає. Створіть першу та надайте до неї доступ.')) ?></div><?php else: ?>
    <div class="folder-grid">
        <?php foreach ($folders as $f): $acl = folder_access_list((int)$f['id']); ?>
            <a class="card folder-card" href="<?= h(url('admin/folder', ['id' => $f['id']])) ?>">
                <div class="fc-head"><?= icon('folder') ?><b><?= h($f['name']) ?></b></div>
                <div class="fc-meta"><?= h(t('{0} файлів · {1}', (int)$f['n'], fmt_size((int)$f['sz']))) ?></div>
                <div class="fc-acl"><?= $acl ? implode(' ', array_map('folder_access_html', $acl)) : badge(t('лише адміністратор'), 'warn') ?></div>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif;
    render_page_end();
}

function folder_form(int $fid, string $do, string $inner, string $cls = 'inline', bool $multipart = false): string {
    return '<form method="post" action="' . h(url('admin/folder/action')) . '" class="' . $cls . '"' . ($multipart ? ' enctype="multipart/form-data"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="id" value="' . $fid . '"><input type="hidden" name="do" value="' . h($do) . '">' . $inner . '</form>';
}

function page_admin_folder(): void {
    admin_guard();
    $f = q1('SELECT * FROM folders WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$f) error_page(404, t('Папку не знайдено.'));
    $fid = (int)$f['id'];
    $acl = folder_access_list($fid);
    $files = q('SELECT f.*, u.login AS uploader FROM files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE folder_id = ? ORDER BY name', [$fid])->fetchAll();
    $mods = array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id');
    $users = array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role IN ('user','moderator') ORDER BY login")->fetchAll(), 'l', 'id');
    $maxPhp = min(ini_bytes(ini_get('upload_max_filesize')), ini_bytes(ini_get('post_max_size')));
    render_page_start($f['name'], 'admin/folders');
    echo back_link('admin/folders', [], t('Папки'));
    page_header($f['name'], 'folder', $f['description'] !== '' ? nl2br(h($f['description'])) : '');
    ?>
    <div class="card">
        <div class="card-head"><h2><?= icon('file') ?><?= h(t('Файли')) ?></h2></div>
        <?= folder_form($fid, 'upload', '<label class="drop grow">' . icon('upload') . '<span>' . h(t('Оберіть файл')) . '</span><input type="file" name="file" required></label><label class="grow">' . h(t('Опис')) . '<input type="text" name="description" maxlength="1000"></label><button class="btn primary">' . icon('upload') . h(t('Завантажити на сервер')) . '</button>', 'inline upload-form', true) ?>
        <p class="sub small"><?= h(t('Файли шифруються на сервері. Обмеження хостингу на розмір: {0}; обмеження FDSK: {1} МБ.', fmt_size($maxPhp), setting_int('max_upload_mb'))) ?></p>
        <?php if ($files): ?>
        <ul class="file-rows">
            <?php foreach ($files as $file): ?>
                <li><?= file_ext_badge($file['name']) ?>
                    <div class="fmeta"><b><?= h($file['name']) ?></b>
                        <small><?= h(fmt_size((int)$file['size'])) ?> · <?= h(fmt_time((int)$file['created_at'])) ?> · <?= h($file['uploader'] ?? '') ?> · <?= h(t('завантажень: {0}', (int)$file['downloads'])) ?></small>
                        <?php if ($file['description'] !== ''): ?><small class="desc"><?= h($file['description']) ?></small><?php endif; ?>
                        <small class="mono muted">SHA-256 <?= h(substr($file['sha256'], 0, 16)) ?>…</small>
                    </div>
                    <a class="btn small" href="<?= h(url('download', ['id' => $file['id']])) ?>" download><?= icon('download') ?></a>
                    <?= folder_form($fid, 'delete_file', '<input type="hidden" name="file_id" value="' . (int)$file['id'] . '"><button class="btn small danger" data-confirm="' . h(t('Видалити файл безповоротно?')) . '">' . icon('trash') . '</button>') ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?><?= empty_state('file', t('Файлів немає.')) ?><?php endif; ?>
    </div>

    <div class="cols">
        <div class="card">
            <h2><?= icon('lock') ?><?= h(t('Хто має доступ')) ?></h2>
            <?php if (!$acl): ?><p class="muted"><?= h(t('Доступ лише в адміністратора.')) ?></p><?php endif; ?>
            <ul class="acl">
                <?php foreach ($acl as $a): ?>
                    <li><span><?= folder_access_html($a) ?></span><?= folder_form($fid, 'acl_remove', '<input type="hidden" name="kind" value="' . h($a['kind']) . '"><input type="hidden" name="ref_id" value="' . (int)$a['ref_id'] . '"><button class="btn small">' . icon('x') . h(t('Прибрати')) . '</button>') ?></li>
                <?php endforeach; ?>
            </ul>
            <?php $usedG = array_map(fn($a) => (int)$a['ref_id'], array_filter($acl, fn($a) => $a['kind'] === 'group')); $freeG = array_filter(groups_all(), fn($g) => !in_array((int)$g['id'], $usedG, true)); ?>
            <?php if ($freeG): ?>
                <label><?= h(t('Відкрити ролям')) ?></label>
                <div class="roles big">
                    <?php foreach ($freeG as $g): ?><?= folder_form($fid, 'acl_add', '<input type="hidden" name="kind" value="group"><input type="hidden" name="ref_id" value="' . (int)$g['id'] . '"><button class="role pick g-' . (int)$g['id'] . '"><i></i>+ ' . h($g['name']) . '</button>', '') ?><?php endforeach; ?>
                </div>
            <?php elseif (!groups_all()): ?>
                <p class="sub small"><?= h(t('Створіть ролі, щоб видавати доступ групам людей.')) ?> <a href="<?= h(url('admin/groups')) ?>"><?= h(t('Ролі')) ?> →</a></p>
            <?php endif; ?>
            <hr>
            <?= folder_form($fid, 'acl_add', '<input type="hidden" name="kind" value="all"><button class="btn">' . icon('users') . h(t('Відкрити всім користувачам')) . '</button>') ?>
            <?php if ($mods): ?><?= folder_form($fid, 'acl_add', '<input type="hidden" name="kind" value="team"><label class="grow">' . h(t('Команді модератора')) . '<select name="ref_id">' . select_options($mods, '') . '</select></label><button class="btn">' . icon('plus') . '</button>') ?><?php endif; ?>
            <?php if ($users): ?><?= folder_form($fid, 'acl_add', '<input type="hidden" name="kind" value="user"><label class="grow">' . h(t('Окремому користувачу')) . '<select name="ref_id">' . select_options($users, '') . '</select></label><button class="btn">' . icon('plus') . '</button>') ?><?php endif; ?>
        </div>
        <div class="card">
            <h2><?= icon('edit') ?><?= h(t('Параметри папки')) ?></h2>
            <?= folder_form($fid, 'rename', '<label>' . h(t('Назва')) . '<input type="text" name="name" value="' . h($f['name']) . '" required maxlength="100"></label><label>' . h(t('Опис')) . '<textarea name="description" rows="2" maxlength="1000">' . h($f['description']) . '</textarea></label><button class="btn">' . icon('save') . h(t('Зберегти')) . '</button>', '') ?>
            <hr>
            <?= folder_form($fid, 'delete', '<button class="btn danger" data-confirm="' . h(t('Видалити папку разом з УСІМА файлами?')) . '">' . icon('trash') . h(t('Видалити папку')) . '</button>', '') ?>
        </div>
    </div>
    <?php
    render_page_end();
}

function ini_bytes(string $v): int {
    $v = trim($v);
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return $n;
}

function action_admin_folder(): void {
    $u = admin_guard();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('admin/folders'));
    $do = post('do');
    if ($do === 'create') {
        $name = mb_substr(post('name'), 0, 100);
        if ($name !== '') {
            q('INSERT INTO folders(name, created_at) VALUES(?, ?)', [$name, time()]);
            $id = (int)db()->lastInsertId();
            audit('folder_create', $name);
            flash(t('Папку створено. Налаштуйте, хто має до неї доступ.'));
            redirect(url('admin/folder', ['id' => $id]));
        }
        redirect(url('admin/folders'));
    }
    $f = q1('SELECT * FROM folders WHERE id = ?', [(int)post('id')]);
    if (!$f) error_page(404, t('Папку не знайдено.'));
    $fid = (int)$f['id'];
    switch ($do) {
        case 'rename':
            q('UPDATE folders SET name = ?, description = ? WHERE id = ?', [mb_substr(post('name'), 0, 100) ?: $f['name'], mb_substr(post('description'), 0, 1000), $fid]);
            audit('folder_update', $f['name']);
            flash(t('Збережено.'));
            break;
        case 'acl_add':
        case 'acl_remove':
            $kind = post('kind');
            $ref = $kind === 'all' ? 0 : (int)post('ref_id');
            if (!in_array($kind, ['all', 'team', 'user', 'group'], true)) break;
            if ($do === 'acl_add') {
                if ($kind === 'group' && !group_by_id($ref)) break;
                if (in_array($kind, ['team', 'user'], true) && !qv('SELECT COUNT(*) FROM users WHERE id = ?', [$ref])) break;
                q('INSERT OR IGNORE INTO folder_access(folder_id, kind, ref_id) VALUES(?,?,?)', [$fid, $kind, $ref]);
            } else {
                q('DELETE FROM folder_access WHERE folder_id = ? AND kind = ? AND ref_id = ?', [$fid, $kind, $ref]);
            }
            audit('folder_' . $do, $f['name'] . ': ' . $kind . '#' . $ref);
            flash(t('Права оновлено.'));
            break;
        case 'upload':
            try {
                $r = store_uploaded_file($_FILES['file'] ?? [], $fid, post('description'), (int)$u['id']);
                audit('file_upload', $f['name'] . '/' . $r['name']);
                flash(t('Файл «{0}» завантажено і зашифровано.', $r['name']));
            } catch (RuntimeException $e) {
                flash($e->getMessage(), 'err');
            }
            break;
        case 'delete_file':
            $file = q1('SELECT * FROM files WHERE id = ? AND folder_id = ?', [(int)post('file_id'), $fid]);
            if ($file) {
                delete_file_row($file);
                audit('file_delete', $f['name'] . '/' . $file['name']);
                flash(t('Файл видалено.'));
            }
            break;
        case 'delete':
            foreach (q('SELECT * FROM files WHERE folder_id = ?', [$fid])->fetchAll() as $file) delete_file_row($file);
            q('DELETE FROM folders WHERE id = ?', [$fid]);
            audit('folder_delete', $f['name']);
            flash(t('Папку видалено.'));
            redirect(url('admin/folders'));
    }
    redirect(url('admin/folder', ['id' => $fid]));
}
