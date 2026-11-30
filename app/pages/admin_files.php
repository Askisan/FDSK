<?php
defined('FDSK') || exit;

require_once __DIR__ . '/admin.php';

function page_admin_folders(): void {
    admin_guard();
    $folders = q('SELECT f.*, (SELECT COUNT(*) FROM files x WHERE x.folder_id = f.id) AS n, (SELECT COALESCE(SUM(size),0) FROM files x WHERE x.folder_id = f.id) AS sz FROM folders f ORDER BY name')->fetchAll();
    render_page_start('Папки та права', 'admin_folders');
    ?>
    <div class="card"><h1>🗂 Папки та права доступу</h1>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="create">
            <label>Нова папка<input type="text" name="name" required maxlength="100"></label>
            <button class="btn primary">➕ Створити</button>
        </form>
        <?php if (!$folders): ?><p class="muted">Папок ще немає. Створіть першу та надайте до неї доступ.</p><?php else: ?>
        <table class="tbl"><thead><tr><th>Папка</th><th>Доступ</th><th>Файлів</th><th>Обсяг</th><th></th></tr></thead><tbody>
            <?php foreach ($folders as $f): $acl = folder_access_list((int)$f['id']); ?>
                <tr><td><b><?= h($f['name']) ?></b></td>
                    <td class="small"><?= $acl ? h(implode('; ', array_map('folder_access_label', $acl))) : '<span class="badge warn">лише адміністратор</span>' ?></td>
                    <td><?= (int)$f['n'] ?></td><td><?= h(fmt_size((int)$f['sz'])) ?></td>
                    <td><a class="btn small" href="<?= h(url('admin_folder', ['id' => $f['id']])) ?>">Керувати</a></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
    </div>
    <?php
    render_page_end();
}

function page_admin_folder(): void {
    admin_guard();
    $f = q1('SELECT * FROM folders WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$f) error_page(404, 'Папку не знайдено.');
    $acl = folder_access_list((int)$f['id']);
    $files = q('SELECT f.*, u.login AS uploader FROM files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE folder_id = ? ORDER BY name', [$f['id']])->fetchAll();
    $mods = array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role = 'moderator' ORDER BY login")->fetchAll(), 'l', 'id');
    $users = array_column(q("SELECT id, login || ' — ' || display_name AS l FROM users WHERE role IN ('user','moderator') ORDER BY login")->fetchAll(), 'l', 'id');
    $maxPhp = min(ini_bytes(ini_get('upload_max_filesize')), ini_bytes(ini_get('post_max_size')));
    render_page_start($f['name'], 'admin_folders');
    $fid = (int)$f['id'];
    ?>
    <div class="card"><p><a href="<?= h(url('admin_folders')) ?>">← До папок</a></p>
        <h1>🗂 <?= h($f['name']) ?></h1>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="do" value="rename">
            <label>Назва<input type="text" name="name" value="<?= h($f['name']) ?>" required maxlength="100"></label>
            <label>Опис<textarea name="description" rows="2" maxlength="1000"><?= h($f['description']) ?></textarea></label>
            <div class="btns"><button class="btn">💾 Зберегти</button></div>
        </form>
    </div>

    <div class="card"><h2>🔐 Хто має доступ</h2>
        <?php if (!$acl): ?><p class="muted">Доступ лише в адміністратора.</p><?php endif; ?>
        <ul class="acl">
            <?php foreach ($acl as $a): ?>
                <li><?= h(folder_access_label($a)) ?>
                    <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="kind" value="<?= h($a['kind']) ?>"><input type="hidden" name="ref_id" value="<?= (int)$a['ref_id'] ?>"><button name="do" value="acl_remove" class="btn small">Прибрати</button></form></li>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="kind" value="all"><button name="do" value="acl_add" class="btn">+ Усім користувачам</button></form>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="kind" value="team">
            <label>Команді модератора<select name="ref_id"><?= select_options($mods, '') ?></select></label><button name="do" value="acl_add" class="btn">+ Додати</button></form>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="kind" value="user">
            <label>Окремому користувачу<select name="ref_id"><?= select_options($users, '') ?></select></label><button name="do" value="acl_add" class="btn">+ Додати</button></form>
    </div>

    <div class="card"><h2>📄 Файли</h2>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" enctype="multipart/form-data" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="do" value="upload">
            <label>Файл<input type="file" name="file" required></label>
            <label>Опис<input type="text" name="description" maxlength="1000"></label>
            <button class="btn primary">⬆️ Завантажити</button>
        </form>
        <p class="muted small">Файли шифруються на сервері. Обмеження хостингу на розмір: <?= h(fmt_size($maxPhp)) ?>; обмеження FDSK: <?= setting_int('max_upload_mb') ?> МБ.</p>
        <?php if ($files): ?>
        <table class="tbl"><thead><tr><th>Файл</th><th>Розмір</th><th>Додано</th><th>Завантажень</th><th></th></tr></thead><tbody>
            <?php foreach ($files as $file): ?>
                <tr><td><b><?= h($file['name']) ?></b><div class="small muted"><?= h($file['description']) ?></div><div class="small muted mono">SHA-256: <?= h(substr($file['sha256'], 0, 16)) ?>…</div></td>
                    <td><?= h(fmt_size((int)$file['size'])) ?></td><td><?= h(fmt_time((int)$file['created_at'])) ?> · <?= h($file['uploader'] ?? '') ?></td><td><?= (int)$file['downloads'] ?></td>
                    <td><a class="btn small" href="<?= h(url('download', ['id' => $file['id']])) ?>" download>⬇️</a>
                        <form method="post" action="<?= h(url('admin_folder_action')) ?>" class="inline" data-confirm="Видалити файл безповоротно?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>"><button name="do" value="delete_file" class="btn small danger">🗑</button></form></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php else: ?><p class="muted">Файлів немає.</p><?php endif; ?>
        <hr>
        <form method="post" action="<?= h(url('admin_folder_action')) ?>" data-confirm="Видалити папку разом з УСІМА файлами?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fid ?>"><button name="do" value="delete" class="btn danger">🗑 Видалити папку</button></form>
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
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('admin_folders'));
    $do = post('do');
    if ($do === 'create') {
        $name = mb_substr(post('name'), 0, 100);
        if ($name !== '') {
            q('INSERT INTO folders(name, created_at) VALUES(?, ?)', [$name, time()]);
            $id = (int)db()->lastInsertId();
            audit('folder_create', $name);
            flash('Папку створено. Налаштуйте, хто має до неї доступ.');
            redirect(url('admin_folder', ['id' => $id]));
        }
        redirect(url('admin_folders'));
    }
    $f = q1('SELECT * FROM folders WHERE id = ?', [(int)post('id')]);
    if (!$f) error_page(404, 'Папку не знайдено.');
    $fid = (int)$f['id'];
    switch ($do) {
        case 'rename':
            q('UPDATE folders SET name = ?, description = ? WHERE id = ?', [mb_substr(post('name'), 0, 100) ?: $f['name'], mb_substr(post('description'), 0, 1000), $fid]);
            audit('folder_update', $f['name']);
            flash('Збережено.');
            break;
        case 'acl_add':
        case 'acl_remove':
            $kind = post('kind');
            $ref = $kind === 'all' ? 0 : (int)post('ref_id');
            if (!in_array($kind, ['all', 'team', 'user'], true)) break;
            if ($do === 'acl_add') {
                if ($kind !== 'all' && !qv('SELECT COUNT(*) FROM users WHERE id = ?', [$ref])) break;
                q('INSERT OR IGNORE INTO folder_access(folder_id, kind, ref_id) VALUES(?,?,?)', [$fid, $kind, $ref]);
            } else {
                q('DELETE FROM folder_access WHERE folder_id = ? AND kind = ? AND ref_id = ?', [$fid, $kind, $ref]);
            }
            audit('folder_' . $do, $f['name'] . ': ' . folder_access_label(['kind' => $kind, 'ref_id' => $ref]));
            flash('Права оновлено.');
            break;
        case 'upload':
            try {
                $r = store_uploaded_file($_FILES['file'] ?? [], $fid, post('description'), (int)$u['id']);
                audit('file_upload', $f['name'] . '/' . $r['name']);
                flash('Файл «' . $r['name'] . '» завантажено і зашифровано.');
            } catch (RuntimeException $e) {
                flash($e->getMessage(), 'err');
            }
            break;
        case 'delete_file':
            $file = q1('SELECT * FROM files WHERE id = ? AND folder_id = ?', [(int)post('file_id'), $fid]);
            if ($file) {
                delete_file_row($file);
                audit('file_delete', $f['name'] . '/' . $file['name']);
                flash('Файл видалено.');
            }
            break;
        case 'delete':
            foreach (q('SELECT * FROM files WHERE folder_id = ?', [$fid])->fetchAll() as $file) delete_file_row($file);
            q('DELETE FROM folders WHERE id = ?', [$fid]);
            audit('folder_delete', $f['name']);
            flash('Папку видалено.');
            redirect(url('admin_folders'));
    }
    redirect(url('admin_folder', ['id' => $fid]));
}
