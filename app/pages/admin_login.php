<?php
defined('FDSK') || exit;

// Вхід адміністратора: логін + пароль + код TOTP (або одноразовий резервний код).
// Доступний лише за секретною адресою index.php?r=adm-<slug>.

function page_admin_login(): void {
    if (is_admin()) redirect(url('admin'));
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ip = client_ip();
        if (rate_count("login:$ip", 900) >= setting_int('login_max_attempts')) {
            $error = t('Забагато спроб. Спробуйте пізніше.');
        } else {
            $login = mb_substr(post('login'), 0, 64);
            $pass = (string)($_POST['password'] ?? '');
            $code = post('code');
            $u = q1("SELECT * FROM users WHERE login = ? AND role = 'admin'", [$login]);
            // Перевірка пароля виконується завжди — однаковий час відповіді для будь-якого логіна
            $hash = $u['password_hash'] ?? '$2y$10$XOJCHezKjzoAQviNgVMK7uVaitR9h4fw5qe54nuY78XetZqDcB5wa';
            $passOk = password_verify($pass, $hash);
            $ok = false;
            if ($u && (int)$u['locked_until'] > time()) {
                $error = t('Обліковий запис тимчасово заблоковано після невдалих спроб.');
            } elseif ($u && $passOk) {
                $secret = dec_str($u['totp_secret_enc'], 'totp');
                $step = $secret ? totp_verify($secret, $code, (int)$u['totp_last_step']) : null;
                if ($step !== null) {
                    q('UPDATE users SET totp_last_step = ? WHERE id = ?', [$step, $u['id']]);
                    $ok = true;
                } elseif (admin_use_recovery_code($u, $code)) {
                    audit('recovery_code_used', '', $u);
                    $ok = true;
                }
            }
            if ($ok) {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
                }
                session_create($u);
                redirect(url('admin'));
            }
            if (!$error) {
                if ($u) {
                    $n = (int)$u['failed_logins'] + 1;
                    q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$n % 10, $n >= 10 ? time() + 1800 : (int)$u['locked_until'], $u['id']]);
                }
                login_failed('admin', 'login «' . $login . '»');
                $error = t('Невірні дані для входу.');
            }
        }
    }
    render_page_start(t('Адміністратор'));
    ?>
    <div class="auth-wrap">
        <div class="card auth">
            <div class="auth-icon admin"><?= icon('shield') ?></div>
            <h1><?= h(t('Вхід адміністратора')) ?></h1>
            <p class="sub"><?= h(t('Пароль і одноразовий код із додатку-автентифікатора.')) ?></p>
            <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
            <form method="post" autocomplete="off">
                <label><?= h(t('Логін')) ?><input type="text" name="login" required maxlength="64" autocomplete="username"></label>
                <label><?= h(t('Пароль')) ?><input type="password" name="password" required autocomplete="current-password"></label>
                <label><?= h(t('Код з додатку (6 цифр) або резервний код')) ?><input type="text" name="code" required maxlength="20" inputmode="numeric" autocomplete="one-time-code" class="mono otp"></label>
                <button type="submit" class="btn primary wide lg"><?= icon('lock') ?><?= h(t('Увійти')) ?></button>
            </form>
        </div>
    </div>
    <?php
    render_page_end();
}

function admin_use_recovery_code(array $u, string $code): bool {
    $code = strtoupper(trim($code));
    if (strlen($code) < 10) return false;
    $hashes = json_decode($u['recovery_codes'] ?? '[]', true) ?: [];
    foreach ($hashes as $i => $hash) {
        if (password_verify($code, $hash)) {
            unset($hashes[$i]);
            q('UPDATE users SET recovery_codes = ? WHERE id = ?', [json_encode(array_values($hashes)), $u['id']]);
            return true;
        }
    }
    return false;
}
