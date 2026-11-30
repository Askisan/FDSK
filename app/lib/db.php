<?php
defined('FDSK') || exit;

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = db_connect(storage_path() . '/fdsk.sqlite');
    }
    return $pdo;
}

function db_connect(string $file): PDO {
    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA secure_delete = ON');
    @chmod($file, 0600);
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q1(string $sql, array $params = []): ?array {
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function qv(string $sql, array $params = []) {
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function db_schema(): array {
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            login TEXT NOT NULL UNIQUE COLLATE NOCASE,
            role TEXT NOT NULL CHECK (role IN ('admin','moderator','user')),
            display_name TEXT NOT NULL DEFAULT '',
            phone TEXT,                       -- нормалізований (для модераторів — ключ зіставлення заявок)
            contact_enc TEXT,                 -- зашифровані контакти (email, telegram)
            password_hash TEXT,               -- лише адміністратор
            totp_secret_enc TEXT,             -- лише адміністратор
            totp_last_step INTEGER NOT NULL DEFAULT 0,
            recovery_codes TEXT,              -- JSON масив хешів
            moderator_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','blocked','pending_key')),
            access_until INTEGER,
            failed_logins INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER NOT NULL DEFAULT 0,
            application_id INTEGER,
            webauthn_handle TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            last_login_at INTEGER
        )",
        "CREATE TABLE IF NOT EXISTS credentials (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            cred_id TEXT NOT NULL UNIQUE,
            public_key TEXT NOT NULL,
            alg INTEGER NOT NULL,
            sign_count INTEGER NOT NULL DEFAULT 0,
            aaguid TEXT,
            name TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            last_used_at INTEGER
        )",
        "CREATE TABLE IF NOT EXISTS sessions (
            id TEXT PRIMARY KEY,              -- sha256 від токена з cookie
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            csrf TEXT NOT NULL,
            ip TEXT NOT NULL,
            ua TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            last_activity INTEGER NOT NULL,
            last_heartbeat INTEGER NOT NULL,
            left_at INTEGER NOT NULL DEFAULT 0,
            revoked INTEGER NOT NULL DEFAULT 0,
            superseded_by TEXT,
            flash TEXT
        )",
        "CREATE TABLE IF NOT EXISTS challenges (
            id TEXT PRIMARY KEY,
            purpose TEXT NOT NULL,
            user_id INTEGER,
            challenge TEXT NOT NULL,
            meta TEXT,
            expires_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code_hash TEXT NOT NULL UNIQUE,
            status TEXT NOT NULL DEFAULT 'new',
            data_enc TEXT NOT NULL,
            photo_file TEXT,
            moderator_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            is_random INTEGER NOT NULL DEFAULT 0,
            note TEXT NOT NULL DEFAULT '',
            ttn TEXT NOT NULL DEFAULT '',
            user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            ip TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE COLLATE NOCASE,
            color TEXT NOT NULL DEFAULT '#5865f2',
            description TEXT NOT NULL DEFAULT '',
            position INTEGER NOT NULL DEFAULT 0,
            created_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS user_groups (
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            group_id INTEGER NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
            PRIMARY KEY (user_id, group_id)
        )",
        "CREATE TABLE IF NOT EXISTS folders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS folder_access (
            folder_id INTEGER NOT NULL REFERENCES folders(id) ON DELETE CASCADE,
            kind TEXT NOT NULL CHECK (kind IN ('all','team','user','group')),
            ref_id INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (folder_id, kind, ref_id)
        )",
        "CREATE TABLE IF NOT EXISTS files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            folder_id INTEGER NOT NULL REFERENCES folders(id) ON DELETE CASCADE,
            name TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            size INTEGER NOT NULL,
            stored_name TEXT NOT NULL UNIQUE,
            sha256 TEXT NOT NULL,
            uploaded_by INTEGER,
            created_at INTEGER NOT NULL,
            downloads INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            user_id INTEGER,
            login TEXT,
            ip TEXT NOT NULL,
            action TEXT NOT NULL,
            details TEXT NOT NULL DEFAULT ''
        )",
        "CREATE INDEX IF NOT EXISTS audit_ts ON audit(ts)",
        "CREATE TABLE IF NOT EXISTS bans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip TEXT NOT NULL,
            reason TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            expires_at INTEGER              -- NULL = назавжди
        )",
        "CREATE INDEX IF NOT EXISTS bans_ip ON bans(ip)",
        "CREATE TABLE IF NOT EXISTS rate (
            key TEXT PRIMARY KEY,
            count INTEGER NOT NULL,
            window_start INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS announcements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            level TEXT NOT NULL DEFAULT 'info' CHECK (level IN ('info','warning','critical')),
            text TEXT NOT NULL,
            starts_at INTEGER,
            ends_at INTEGER,
            active INTEGER NOT NULL DEFAULT 1,
            created_by INTEGER,
            created_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )",
    ];
}

function setting_defaults(): array {
    return [
        'registration_open' => '1',
        'np_city' => '',
        'np_branch' => '',
        'np_recipient' => '',
        'np_phone' => '',
        'key_instructions' => '',
        'uv_required' => '1',
        'session_idle_min' => '10',
        'reauth_window_min' => '20',
        'session_absolute_h' => '12',
        'heartbeat_grace_s' => '180',
        'download_grace_s' => '90',
        'leave_grace_s' => '10',
        'logout_on_leave' => '1',
        'random_ttl_days' => '7',
        'rejected_ttl_days' => '30',
        'delete_photo_on_activation' => '1',
        'login_max_attempts' => '5',
        'ban_minutes' => '60',
        'apply_per_ip_per_day' => '3',
        'max_upload_mb' => '512',
        'schema_version' => '1',
        'app_version' => '2.0.0',
    ];
}

function setting(string $key): string {
    if ($key === 'key_instructions') {
        $v = setting_raw($key);
        return $v !== '' ? $v : t("Придбайте апаратний FIDO2-ключ (наприклад YubiKey 5 / Security Key, Token2, Feitian).\nКлюч має бути новим, у заводському пакуванні.");
    }
    return setting_raw($key);
}

function setting_raw(string $key): string {
    if (!isset($GLOBALS['FDSK_SETTINGS'])) {
        $cache = setting_defaults();
        foreach (q('SELECT key, value FROM settings')->fetchAll() as $r) $cache[$r['key']] = $r['value'];
        $GLOBALS['FDSK_SETTINGS'] = $cache;
    }
    return $GLOBALS['FDSK_SETTINGS'][$key] ?? '';
}

function setting_int(string $key): int {
    return (int)setting($key);
}

function setting_set(string $key, string $value): void {
    q('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
    if (isset($GLOBALS['FDSK_SETTINGS'])) $GLOBALS['FDSK_SETTINGS'][$key] = $value;
}

const FDSK_SCHEMA = 3;

/**
 * Оновлення схеми для вже встановлених копій. Ідемпотентне: можна запускати повторно.
 * Повертає список виконаних кроків (для сторінки оновлення).
 */
function db_migrate(): array {
    $done = [];
    $pdo = db();
    $cols = array_column(q('PRAGMA table_info(sessions)')->fetchAll(), 'name');
    if (!in_array('superseded_by', $cols, true)) {
        $pdo->exec('ALTER TABLE sessions ADD COLUMN superseded_by TEXT');
        $done[] = 'sessions.superseded_by';
    }
    // v3: групи (ролі)
    $tables = array_column(q("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(), 'name');
    foreach (db_schema() as $sql) $pdo->exec($sql); // створює відсутні таблиці
    if (!in_array('groups', $tables, true)) $done[] = 'groups';
    if (!in_array('user_groups', $tables, true)) $done[] = 'user_groups';
    // folder_access: дозволити kind = 'group' (SQLite не змінює CHECK — перестворюємо таблицю)
    $def = (string)qv("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'folder_access'");
    if (!str_contains($def, "'group'")) {
        $pdo->beginTransaction();
        $pdo->exec("CREATE TABLE folder_access_new (
            folder_id INTEGER NOT NULL REFERENCES folders(id) ON DELETE CASCADE,
            kind TEXT NOT NULL CHECK (kind IN ('all','team','user','group')),
            ref_id INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (folder_id, kind, ref_id)
        )");
        $pdo->exec('INSERT INTO folder_access_new SELECT folder_id, kind, ref_id FROM folder_access');
        $pdo->exec('DROP TABLE folder_access');
        $pdo->exec('ALTER TABLE folder_access_new RENAME TO folder_access');
        $pdo->commit();
        $done[] = 'folder_access.group';
    }
    setting_set('schema_version', (string)FDSK_SCHEMA);
    if ($done) setting_set('last_migration', json_encode(['at' => time(), 'steps' => $done]));
    return $done;
}
