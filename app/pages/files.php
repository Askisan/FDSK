<?php
defined('FDSK') || exit;

function file_ext_badge(string $name): string {
    $ext = strtoupper(pathinfo($name, PATHINFO_EXTENSION));
    return '<span class="ext">' . h($ext !== '' ? mb_substr($ext, 0, 4) : 'FILE') . '</span>';
}

function page_files(): void {
    $u = require_login();
    session_touch(true);
    $folders = folders_for_user($u);
    $current = (int)($_GET['f'] ?? ($folders[0]['id'] ?? 0));
    if ($current && !user_can_folder($u, $current)) error_page(403, t('Немає доступу до цієї папки.'));
    $files = $current ? q('SELECT * FROM files WHERE folder_id = ? ORDER BY name', [$current])->fetchAll() : [];
    $counts = array_column(q('SELECT folder_id, COUNT(*) AS n FROM files GROUP BY folder_id')->fetchAll(), 'n', 'folder_id');
    render_page_start(t('Файли'), 'files');
    page_header(t('Файли'), 'folder', h(t('Вітаємо, {0}!', $u['display_name'] ?: $u['login'])));
    if (!$folders) {
        echo '<div class="card">' . empty_state('folder', t('Вам ще не відкрито доступ до жодної папки.')) . '</div>';
        render_page_end();
        return;
    }
    $folder = q1('SELECT * FROM folders WHERE id = ?', [$current]);
    ?>
    <div class="files-layout">
        <nav class="folder-list card">
            <?php foreach ($folders as $f): ?>
                <a href="<?= h(url('files', ['f' => $f['id']])) ?>" class="<?= (int)$f['id'] === $current ? 'active' : '' ?>"><?= icon('folder') ?><span><?= h($f['name']) ?></span><small><?= (int)($counts[$f['id']] ?? 0) ?></small></a>
            <?php endforeach; ?>
        </nav>
        <section class="card grow">
            <h2><?= h($folder['name']) ?></h2>
            <?php if ($folder['description'] !== ''): ?><p class="sub"><?= nl2br(h($folder['description'])) ?></p><?php endif; ?>
            <div class="hint"><?= icon('info') ?><span><?= h(t('Завантаження перерветься, якщо ви закриєте сторінку або вийдете. Після {0} хв бездіяльності потрібно знову увійти з ключем протягом {1} хв — інакше завантаження буде перервано.', setting_int('session_idle_min'), setting_int('reauth_window_min'))) ?></span></div>
            <?php if (!$files): ?><?= empty_state('file', t('Папка порожня.')) ?><?php else: ?>
            <ul class="file-rows">
                <?php foreach ($files as $file): ?>
                    <li>
                        <?= file_ext_badge($file['name']) ?>
                        <div class="fmeta"><b><?= h($file['name']) ?></b>
                            <small><?= h(fmt_size((int)$file['size'])) ?> · <?= h(fmt_time((int)$file['created_at'])) ?></small>
                            <?php if ($file['description'] !== ''): ?><small class="desc"><?= h($file['description']) ?></small><?php endif; ?>
                        </div>
                        <a class="btn primary" href="<?= h(url('download', ['id' => $file['id']])) ?>" download><?= icon('download') ?><span class="hide-sm"><?= h(t('Завантажити')) ?></span></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    </div>
    <?php
    render_page_end();
}

/**
 * Потокова видача файлу. Перед кожним блоком (1 МіБ) перевіряється download_allowed():
 *   — сесію не завершено (вихід, примусове завершення, блокування);
 *   — сторінка сайту відкрита (heartbeat не старший за download_grace_s), користувач не пішов із сайту;
 *   — після бездіяльності (session_idle_min) завантаження триває ще reauth_window_min хвилин;
 *     якщо за цей час користувач увійшов знову — продовжується без обриву.
 */
function action_download(): void {
    $u = require_login();
    $file = q1('SELECT * FROM files WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$file || !user_can_folder($u, (int)$file['folder_id'])) {
        audit('download_denied', '#' . (int)($_GET['id'] ?? 0));
        error_page(404, t('Файл не знайдено.'));
    }
    $sid = current_session()['id'];
    session_touch(true);
    $path = file_path($file['stored_name']);
    if (!is_file($path)) error_page(404, t('Файл відсутній у сховищі.'));

    audit('download_start', '#' . $file['id'] . ' ' . $file['name']);
    q('UPDATE files SET downloads = downloads + 1 WHERE id = ?', [$file['id']]);

    @set_time_limit(0);
    ignore_user_abort(true);
    while (ob_get_level() > 0) ob_end_clean();
    $ascii = preg_replace('/[^\x20-\x7E]/', '_', str_replace(['"', '\\'], '', $file['name']));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['name']));
    header('Content-Length: ' . $file['size']);
    header('X-Accel-Buffering: no');
    header('Accept-Ranges: none');

    $grace = max(20, setting_int('download_grace_s'));
    $sent = 0;
    $reason = '';
    $ok = decrypt_file($path, file_aad($file['stored_name']), function (string $chunk) use ($sid, $grace, &$sent, &$reason) {
        if (connection_aborted()) { $reason = 'connection closed'; return false; }
        if (!download_allowed($sid, $grace)) { $reason = 'session ended / page closed / no re-login'; return false; }
        echo $chunk;
        flush();
        $sent += strlen($chunk);
        return true;
    });
    if ($ok) {
        audit('download_done', '#' . $file['id'] . ' ' . $file['name']);
    } else {
        audit('download_aborted', '#' . $file['id'] . ' ' . $file['name'] . ' — ' . ($reason ?: 'decrypt error') . ', ' . fmt_size($sent));
    }
    exit;
}
