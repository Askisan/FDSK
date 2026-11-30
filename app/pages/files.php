<?php
defined('FDSK') || exit;

function page_files(): void {
    $u = require_login();
    session_touch(true);
    $folders = folders_for_user($u);
    $current = (int)($_GET['f'] ?? ($folders[0]['id'] ?? 0));
    if ($current && !user_can_folder($u, $current)) error_page(403, 'Немає доступу до цієї папки.');
    $files = $current ? q('SELECT * FROM files WHERE folder_id = ? ORDER BY name', [$current])->fetchAll() : [];
    render_page_start('Файли', 'files');
    ?>
    <div class="layout">
        <aside class="card side">
            <h3>Папки</h3>
            <?php if (!$folders): ?><p class="muted">Вам ще не відкрито доступ до жодної папки.</p><?php endif; ?>
            <ul class="folders">
                <?php foreach ($folders as $f): ?>
                    <li><a href="<?= h(url('files', ['f' => $f['id']])) ?>" class="<?= (int)$f['id'] === $current ? 'active' : '' ?>">🗂 <?= h($f['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </aside>
        <section class="card grow">
            <?php if ($current): $folder = q1('SELECT * FROM folders WHERE id = ?', [$current]); ?>
                <h2>🗂 <?= h($folder['name']) ?></h2>
                <?php if ($folder['description'] !== ''): ?><p class="muted"><?= nl2br(h($folder['description'])) ?></p><?php endif; ?>
                <p class="hint">⚠️ Завантаження перерветься, якщо ви закриєте цю сторінку, вийдете із системи або сесію буде завершено.</p>
                <?php if (!$files): ?><p class="muted">Папка порожня.</p><?php else: ?>
                <table class="tbl">
                    <thead><tr><th>Файл</th><th>Розмір</th><th>Додано</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($files as $file): ?>
                        <tr>
                            <td><b><?= h($file['name']) ?></b><?php if ($file['description'] !== ''): ?><div class="muted small"><?= nl2br(h($file['description'])) ?></div><?php endif; ?></td>
                            <td><?= h(fmt_size((int)$file['size'])) ?></td>
                            <td><?= h(fmt_time((int)$file['created_at'])) ?></td>
                            <td><a class="btn small" href="<?= h(url('download', ['id' => $file['id']])) ?>" download>⬇️ Завантажити</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
    <?php
    render_page_end();
}

/**
 * Потокова видача файлу. Перед кожним блоком (1 МіБ) перевіряється, що:
 *   — сесія не завершена (вихід, примусове завершення адміністратором, блокування);
 *   — сторінка сайту відкрита (heartbeat не старший за download_grace_s);
 *   — користувач не пішов із сайту;
 *   — з'єднання з браузером не обірване.
 * Якщо умова порушена — передачу обривають.
 */
function action_download(): void {
    $u = require_login();
    $file = q1('SELECT * FROM files WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$file || !user_can_folder($u, (int)$file['folder_id'])) {
        audit('download_denied', 'Файл #' . (int)($_GET['id'] ?? 0));
        error_page(404, 'Файл не знайдено.');
    }
    $sid = current_session()['id'];
    session_touch(true);
    $path = file_path($file['stored_name']);
    if (!is_file($path)) error_page(404, 'Файл відсутній у сховищі.');

    audit('download_start', '#' . $file['id'] . ' ' . $file['name']);
    q('UPDATE files SET downloads = downloads + 1 WHERE id = ?', [$file['id']]);

    @set_time_limit(0);
    ignore_user_abort(true); // самі контролюємо обрив, щоб записати його в журнал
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
        if (connection_aborted()) { $reason = 'з’єднання обірване'; return false; }
        $s = q1('SELECT * FROM sessions WHERE id = ?', [$sid]);
        if (!$s || !session_row_valid($s, $grace)) { $reason = 'сесію завершено або сторінку закрито'; return false; }
        $usr = q1('SELECT * FROM users WHERE id = ?', [$s['user_id']]);
        if (!$usr || !user_can_login($usr)) { $reason = 'обліковий запис заблоковано'; return false; }
        echo $chunk;
        flush();
        $sent += strlen($chunk);
        return true;
    });
    if ($ok) {
        audit('download_done', '#' . $file['id'] . ' ' . $file['name']);
    } else {
        audit('download_aborted', '#' . $file['id'] . ' ' . $file['name'] . ' — ' . ($reason ?: 'помилка розшифрування') . ', передано ' . fmt_size($sent));
    }
    exit;
}
