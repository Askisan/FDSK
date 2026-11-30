<?php
defined('FDSK') || exit;

// Групи (ролі) користувачів — як ролі в Discord: назва + колір, у людини може бути кілька ролей.
// Доступ до папок видається ролям.

const ROLE_PALETTE = ['#5865f2', '#57f287', '#fee75c', '#eb459e', '#ed4245', '#3ba55c', '#faa61a', '#00b0f4', '#9b59b6', '#e67e22', '#1abc9c', '#95a5a6'];

function groups_all(): array {
    static $all = null;
    if ($all === null) $all = q('SELECT g.*, (SELECT COUNT(*) FROM user_groups ug WHERE ug.group_id = g.id) AS members FROM groups g ORDER BY g.position, g.name COLLATE NOCASE')->fetchAll();
    return $all;
}

function group_by_id(int $id): ?array {
    foreach (groups_all() as $g) if ((int)$g['id'] === $id) return $g;
    return null;
}

function valid_color(string $c): ?string {
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : null;
}

/** Ролі кількох користувачів одним запитом: [user_id => [group, ...]] */
function user_groups_map(array $userIds): array {
    $map = [];
    $userIds = array_values(array_unique(array_map('intval', $userIds)));
    if (!$userIds) return $map;
    $in = implode(',', array_fill(0, count($userIds), '?'));
    foreach (q("SELECT ug.user_id, g.* FROM user_groups ug JOIN groups g ON g.id = ug.group_id WHERE ug.user_id IN ($in) ORDER BY g.position, g.name COLLATE NOCASE", $userIds)->fetchAll() as $r) {
        $map[(int)$r['user_id']][] = $r;
    }
    return $map;
}

function user_group_ids(int $userId): array {
    return array_map('intval', array_column(q('SELECT group_id FROM user_groups WHERE user_id = ?', [$userId])->fetchAll(), 'group_id'));
}

/** Замінює набір ролей користувача. Повертає [додані, прибрані] назви для журналу. */
function set_user_groups(int $userId, array $groupIds): array {
    $valid = array_map('intval', array_column(groups_all(), 'id'));
    $new = array_values(array_intersect(array_map('intval', $groupIds), $valid));
    $old = user_group_ids($userId);
    $add = array_diff($new, $old);
    $del = array_diff($old, $new);
    foreach ($add as $g) q('INSERT OR IGNORE INTO user_groups(user_id, group_id) VALUES(?, ?)', [$userId, $g]);
    foreach ($del as $g) q('DELETE FROM user_groups WHERE user_id = ? AND group_id = ?', [$userId, $g]);
    $name = fn($id) => group_by_id($id)['name'] ?? '#' . $id;
    return [array_map($name, $add), array_map($name, $del)];
}

/** Кольоровий «чип» ролі. */
function role_chip(array $g, string $extra = ''): string {
    return '<span class="role g-' . (int)$g['id'] . '"><i></i>' . h($g['name']) . $extra . '</span>';
}

function role_chips(array $groups): string {
    return $groups ? '<span class="roles">' . implode('', array_map('role_chip', $groups)) . '</span>' : '';
}

/** Поле вибору ролей (чекбокси-чипи) для форм. */
function role_picker(array $selected, string $name = 'groups[]'): string {
    $all = groups_all();
    if (!$all) return '<p class="sub small">' . h(t('Ролей ще немає.')) . ' <a href="' . h(url('admin/groups')) . '">' . h(t('Створити роль')) . ' →</a></p>';
    $out = '<div class="role-picker">';
    foreach ($all as $g) {
        $out .= '<label class="role pick g-' . (int)$g['id'] . '"><input type="checkbox" name="' . h($name) . '" value="' . (int)$g['id'] . '"'
            . (in_array((int)$g['id'], array_map('intval', $selected), true) ? ' checked' : '') . '><i></i>' . h($g['name']) . '</label>';
    }
    return $out . '</div>';
}

function posted_group_ids(): array {
    $v = $_POST['groups'] ?? [];
    return is_array($v) ? array_map('intval', array_filter($v, 'is_scalar')) : [];
}

/** CSS з кольорами ролей (окремий файл, бо CSP забороняє inline-стилі). */
function groups_css(): string {
    $css = '';
    foreach (groups_all() as $g) {
        $c = valid_color($g['color']) ?? '#95a5a6';
        $css .= '.g-' . (int)$g['id'] . '{--rc:' . $c . '}';
    }
    return $css;
}

function groups_css_version(): string {
    return substr(md5(groups_css()), 0, 8);
}
