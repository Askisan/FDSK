<?php
defined('FDSK') || exit;

// Файли зберігаються зашифрованими під випадковими іменами в каталозі сховища
// (за замовчуванням — поза public_html). Ім'я файлу від користувача — лише в БД.

function file_path(string $stored): string {
    if (!preg_match('/^[a-f0-9]{48}$/', $stored)) throw new RuntimeException('Bad stored name');
    return storage_path('files') . '/' . $stored;
}

function file_aad(string $stored): string {
    return 'file:' . $stored;
}

function sanitize_filename(string $name): string {
    $name = basename(str_replace(["\0", '\\'], ['', '/'], $name));
    $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]/u', '', $name);
    $name = trim($name, " .");
    if ($name === '') $name = 'file';
    return mb_substr($name, 0, 180);
}

function store_uploaded_file(array $f, int $folderId, string $description, int $userId): array {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException(t('Файл не завантажено (код помилки {0}).', (int)($f['error'] ?? -1)));
    }
    $max = max(1, setting_int('max_upload_mb')) * 1048576;
    if ($f['size'] > $max) throw new RuntimeException(t('Файл завеликий.'));
    $stored = bin2hex(random_bytes(24));
    $sha = encrypt_file($f['tmp_name'], file_path($stored), file_aad($stored));
    @unlink($f['tmp_name']);
    $name = sanitize_filename($f['name']);
    q('INSERT INTO files(folder_id, name, description, size, stored_name, sha256, uploaded_by, created_at) VALUES(?,?,?,?,?,?,?,?)', [
        $folderId, $name, mb_substr($description, 0, 1000), (int)$f['size'], $stored, $sha, $userId, time(),
    ]);
    return ['id' => (int)db()->lastInsertId(), 'name' => $name];
}

function delete_file_row(array $file): void {
    $p = file_path($file['stored_name']);
    if (is_file($p)) {
        // Перезаписуємо перед видаленням (наскільки дозволяє файлова система хостингу)
        $size = filesize($p);
        $fh = fopen($p, 'r+');
        if ($fh) {
            $left = $size;
            while ($left > 0) { $n = min($left, 1048576); fwrite($fh, random_bytes($n)); $left -= $n; }
            fclose($fh);
        }
        unlink($p);
    }
    q('DELETE FROM files WHERE id = ?', [$file['id']]);
}

// ---------- права доступу до папок ----------

/** Ідентифікатор команди користувача: модератор — власна команда, користувач — команда свого модератора. */
function user_team_id(array $u): int {
    return $u['role'] === 'moderator' ? (int)$u['id'] : (int)($u['moderator_id'] ?? 0);
}

function folders_for_user(array $u): array {
    if ($u['role'] === 'admin') {
        return q('SELECT * FROM folders ORDER BY name')->fetchAll();
    }
    return q("SELECT DISTINCT f.* FROM folders f JOIN folder_access a ON a.folder_id = f.id
              WHERE a.kind = 'all' OR (a.kind = 'team' AND a.ref_id = ? AND ? > 0) OR (a.kind = 'user' AND a.ref_id = ?)
                 OR (a.kind = 'group' AND a.ref_id IN (SELECT group_id FROM user_groups WHERE user_id = ?))
              ORDER BY f.name", [user_team_id($u), user_team_id($u), $u['id'], $u['id']])->fetchAll();
}

function user_can_folder(array $u, int $folderId): bool {
    foreach (folders_for_user($u) as $f) if ((int)$f['id'] === $folderId) return true;
    return false;
}

function folder_access_list(int $folderId): array {
    return q('SELECT kind, ref_id FROM folder_access WHERE folder_id = ?', [$folderId])->fetchAll();
}

function folder_access_label(array $a): string {
    if ($a['kind'] === 'all') return t('Усі користувачі');
    if ($a['kind'] === 'group') return t('Роль: {0}', group_by_id((int)$a['ref_id'])['name'] ?? '#' . $a['ref_id']);
    $u = q1('SELECT login, display_name FROM users WHERE id = ?', [$a['ref_id']]);
    $name = $u ? ($u['display_name'] ?: $u['login']) . ' (' . $u['login'] . ')' : '#' . $a['ref_id'];
    return $a['kind'] === 'team' ? t('Команда: {0}', $name) : t('Користувач: {0}', $name);
}

function storage_usage(): int {
    return (int)qv('SELECT COALESCE(SUM(size), 0) FROM files');
}

/** Як folder_access_label, але для ролі — кольоровий чип. */
function folder_access_html(array $a): string {
    if ($a['kind'] === 'group' && ($g = group_by_id((int)$a['ref_id']))) return role_chip($g);
    return badge(folder_access_label($a), $a['kind'] === 'all' ? 'st-active' : '');
}
