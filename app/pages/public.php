<?php
defined('FDSK') || exit;

function action_lang(): void {
    $to = gets('to') === 'en' ? 'en' : 'uk';
    setcookie('fdsk_lang', $to, ['expires' => time() + 31536000, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    $back = gets('back');
    if ($back === '' || $back[0] !== '/' || str_starts_with($back, '//') || str_contains($back, '\\')) $back = url('login');
    redirect($back);
}

function page_login(): void {
    if (current_user()) redirect(url('files'));
    $idle = idle_session();
    $u = null;
    if ($idle && (q1('SELECT role FROM users WHERE id = ?', [$idle['user_id']])['role'] ?? '') === 'admin') {
        // Адміністратор входить паролем і кодом 2FA, а не ключем
        page_admin_reauth($idle);
        return;
    }
    render_page_start(t('Вхід'));
    ?>
    <div class="auth-wrap">
        <div class="card auth">
            <div class="auth-icon"><?= icon('key') ?></div>
            <h1><?= h(t('Вхід до сховища')) ?></h1>
            <?php if ($idle): $u = q1('SELECT login FROM users WHERE id = ?', [$idle['user_id']]); ?>
                <div class="flash flash-warn"><?= icon('clock') ?><span>
                    <?= h(t('Сесію призупинено через бездіяльність. Завантаження, що вже йдуть, тривають — увійдіть знову з ключем, інакше їх буде перервано.')) ?>
                    <b class="countdown" data-countdown="<?= session_reauth_left($idle) ?>"></b>
                </span></div>
            <?php else: ?>
                <p class="sub"><?= h(t('Вхід можливий лише з апаратним FIDO2-ключем, виданим адміністратором.')) ?></p>
            <?php endif; ?>
            <form id="fido-login" data-begin="<?= h(url('login/begin')) ?>" data-finish="<?= h(url('login/finish')) ?>">
                <label><?= h(t('Логін')) ?><input type="text" name="login" autocomplete="username" required maxlength="64" autofocus value="<?= h($u['login'] ?? '') ?>"></label>
                <button type="submit" class="btn primary wide lg"><?= icon('key') ?><?= h(t('Увійти з ключем')) ?></button>
                <div class="msg" role="status"></div>
            </form>
            <ol class="steps-mini">
                <li><?= h(t('Вставте ключ у USB або прикладіть до NFC')) ?></li>
                <li><?= h(t('Введіть PIN-код ключа')) ?></li>
                <li><?= h(t('Торкніться ключа')) ?></li>
            </ol>
        </div>
        <div class="auth-links">
            <a class="tile" href="<?= h(url('apply')) ?>"><?= icon('userplus') ?><span><b><?= h(t('Подати заявку')) ?></b><small><?= h(t('Отримати доступ до сховища')) ?></small></span></a>
            <a class="tile" href="<?= h(url('status')) ?>"><?= icon('search') ?><span><b><?= h(t('Статус заявки')) ?></b><small><?= h(t('Перевірити за кодом заявки')) ?></small></span></a>
        </div>
    </div>
    <?php
    render_page_end();
}

function api_login_begin(): void {
    require_xhr();
    $in = json_in();
    $login = mb_substr(trim((string)($in['login'] ?? '')), 0, 64);
    $ip = client_ip();
    if (rate_count('login:' . $ip, 900) >= setting_int('login_max_attempts')) {
        json_out(['ok' => false, 'error' => t('Забагато спроб. Спробуйте пізніше.')], 429);
    }
    // Кожен виклик створює запис challenge у БД — обмежуємо частоту, щоб не можна було засмітити базу
    $n = rate_hit('login_begin:' . $ip, 900);
    if ($n > 30) {
        if ($n === 31) audit('login_begin_flood', $ip);
        if ($n > 120) ban_ip($ip, max(5, setting_int('ban_minutes')), t('Забагато запитів. Спробуйте пізніше.'));
        json_out(['ok' => false, 'error' => t('Забагато запитів. Спробуйте пізніше.')], 429);
    }
    $u = $login !== '' ? q1("SELECT * FROM users WHERE login = ? AND role IN ('user','moderator')", [$login]) : null;
    $ids = $u ? array_column(q('SELECT cred_id FROM credentials WHERE user_id = ?', [$u['id']])->fetchAll(), 'cred_id') : [];
    if (!$ids) $ids = wa_fake_cred_ids($login); // однакова відповідь для неіснуючих логінів
    $challenge = random_bytes(32);
    challenge_create('login', $u ? (int)$u['id'] : null, $challenge);
    json_out(['ok' => true, 'options' => wa_login_options($challenge, $ids)]);
}

function api_login_finish(): void {
    require_xhr();
    $in = json_in();
    $c = challenge_take('login');
    if (!$c) json_out(['ok' => false, 'error' => t('Час вийшов. Спробуйте ще раз.')], 400);
    $fail = function (string $why) {
        login_failed('fido', $why);
        json_out(['ok' => false, 'error' => t('Вхід не вдався. Перевірте логін і ключ.')], 403);
    };
    if (!$c['user_id']) $fail('unknown login');
    $rawId = (string)($in['credential']['rawId'] ?? '');
    $cred = q1('SELECT * FROM credentials WHERE cred_id = ? AND user_id = ?', [$rawId, $c['user_id']]);
    if (!$cred) $fail('key does not belong to user #' . $c['user_id']);
    try {
        $count = wa_verify_assertion($in['credential'], $c['challenge_bin'], $cred);
    } catch (Throwable $e) {
        $fail('key #' . $cred['id'] . ': ' . $e->getMessage());
    }
    q('UPDATE credentials SET sign_count = ?, last_used_at = ? WHERE id = ?', [$count, time(), $cred['id']]);
    $u = q1('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
    if (!user_can_login($u)) {
        audit('login_denied', 'inactive / expired', $u);
        json_out(['ok' => false, 'error' => t('Доступ заблоковано або термін доступу закінчився. Зверніться до відповідального.')], 403);
    }
    session_create($u);
    if ($u['application_id']) {
        $a = q1("SELECT * FROM applications WHERE id = ? AND status IN ('key_registered','key_sent')", [$u['application_id']]);
        if ($a) {
            q("UPDATE applications SET status = 'done', updated_at = ? WHERE id = ?", [time(), $a['id']]);
            if (setting('delete_photo_on_activation') === '1') app_delete_photo($a);
        }
    }
    json_out(['ok' => true, 'redirect' => url('files')]);
}

function action_logout(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('login'));
    $s = current_session() ?? raw_session();
    if (!$s || !is_string($_POST['csrf'] ?? null) || !hash_equals($s['csrf'], $_POST['csrf'])) redirect(url('login'));
    session_destroy_current();
    redirect(url('login'));
}

function api_heartbeat(): void {
    require_xhr();
    $s = raw_session();
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$s || !is_string($tok) || !hash_equals($s['csrf'], $tok)) json_out(['ok' => false, 'error' => 'auth', 'login' => url('login')], 401);
    $state = session_state($s);
    if ($state === 'idle') {
        // Сторінка ще відкрита — підтримуємо «присутність», щоб завантаження не обірвалось, але інтерфейс закритий
        q('UPDATE sessions SET last_heartbeat = ?, left_at = 0 WHERE id = ?', [time(), $s['id']]);
        json_out(['ok' => false, 'error' => 'idle', 'login' => url('login', ['reauth' => 1]), 'left' => session_reauth_left($s)], 401);
    }
    if (!current_user()) json_out(['ok' => false, 'error' => 'auth', 'login' => url('login')], 401);
    $in = json_in();
    session_touch(!empty($in['active']));
    $s = q1('SELECT last_activity FROM sessions WHERE id = ?', [$s['id']]);
    $idleIn = (int)$s['last_activity'] + 60 * max(1, setting_int('session_idle_min')) - time();
    json_out(['ok' => true, 'announcements' => active_announcements(), 'idle_in' => $idleIn]);
}

/** Сторінку закрито або виконано перехід: navigator.sendBeacon (form-urlencoded, з CSRF). */
function api_leave(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;
    $s = raw_session();
    if ($s && is_string($_POST['csrf'] ?? null) && hash_equals($s['csrf'], $_POST['csrf'])) {
        q('UPDATE sessions SET left_at = ? WHERE id = ?', [time(), $s['id']]);
    }
    http_response_code(204);
    exit;
}

// ---------- заявка ----------

function page_apply(): void {
    $errors = [];
    $vals = [];
    $ip = client_ip();
    if (setting('registration_open') !== '1') {
        render_page_start(t('Заявка'));
        echo '<div class="card narrow center-text"><div class="big-icon">' . icon('lock') . '</div><h1>' . h(t('Подання заявок тимчасово закрито')) . '</h1><p>' . back_link('login') . '</p></div>';
        render_page_end();
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (apply_fields() as $k => [$label, $req]) {
            $vals[$k] = mb_substr(post($k), 0, 200);
            if ($req && $vals[$k] === '') $errors[] = t('Заповніть поле «{0}».', $label);
        }
        $t = (int)post('t');
        if (post('website') !== '' || $t === 0 || time() - $t < 5) $errors[] = t('Форму відхилено. Спробуйте ще раз.');
        if (!post('consent')) $errors[] = t('Потрібна згода на обробку персональних даних.');
        if ($vals['unit'] !== '' && !preg_match('/^[АA]\d{4}$/u', $vals['unit'])) $errors[] = t('Військова частина — у форматі А1234.');
        if ($vals['idcard'] !== '' && !preg_match('/^[А-ЯІЇЄҐ]{2}\d{6}$/u', mb_strtoupper($vals['idcard']))) $errors[] = t('Номер квитка — у форматі АА123456.');
        $phone = normalize_phone($vals['phone']);
        $respPhone = normalize_phone($vals['resp_phone']);
        if ($vals['phone'] !== '' && !$phone) $errors[] = t('Неправильний формат вашого телефону.');
        if ($vals['resp_phone'] !== '' && !$respPhone) $errors[] = t('Неправильний формат телефону відповідального.');
        if ($vals['email'] !== '' && !filter_var($vals['email'], FILTER_VALIDATE_EMAIL)) $errors[] = t('Неправильна адреса пошти.');
        if (rate_count("apply:$ip", 86400) >= max(1, setting_int('apply_per_ip_per_day'))) $errors[] = t('Ліміт заявок з вашої адреси на сьогодні вичерпано.');
        $photo = null;
        if (!$errors) {
            try { $photo = process_id_photo($_FILES['photo'] ?? []); } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
        }
        if (!$errors) {
            rate_hit("apply:$ip", 86400);
            $vals['unit'] = 'А' . mb_substr($vals['unit'], 1);
            $vals['idcard'] = mb_strtoupper($vals['idcard']);
            $vals['phone'] = $phone;
            $vals['resp_phone'] = $respPhone;
            $mod = moderator_by_phone($respPhone);
            $code = random_code(3, 4);
            $photoName = bin2hex(random_bytes(24));
            encrypt_blob($photo, app_photo_path($photoName), 'photo:' . $photoName);
            $now = time();
            q('INSERT INTO applications(code_hash, status, data_enc, photo_file, moderator_id, is_random, ip, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)', [
                app_code_hash($code), 'new', enc_json($vals, 'app'), $photoName, $mod['id'] ?? null, $mod ? 0 : 1, $ip, $now, $now,
            ]);
            audit('app_created', '#' . db()->lastInsertId() . ($mod ? ' → ' . $mod['login'] : ' — random'), ['id' => null, 'login' => 'guest']);
            render_page_start(t('Заявку подано'));
            ?>
            <div class="card narrow center-text">
                <div class="big-icon ok"><?= icon('check') ?></div>
                <h1><?= h(t('Заявку подано')) ?></h1>
                <p><?= h(t('Ваш код заявки — збережіть його, він показується лише один раз:')) ?></p>
                <p class="code-big" data-copy><?= h($code) ?></p>
                <p class="sub"><?= h(t('За цим кодом ви зможете перевірити статус і отримати подальші інструкції.')) ?></p>
                <p><a class="btn primary" href="<?= h(url('status')) ?>"><?= icon('search') ?><?= h(t('Перевірити статус')) ?></a></p>
            </div>
            <?php
            render_page_end();
            return;
        }
    }
    $groups = [
        t('Особисті дані') => ['name', 'idcard', 'phone', 'email', 'telegram'],
        t('Підрозділ') => ['unit', 'brigade', 'platoon'],
        t('Відповідальний') => ['resp_name', 'resp_phone'],
        t('Повернення ключа (Нова пошта)') => ['np_city', 'np_branch'],
    ];
    $fields = apply_fields();
    render_page_start(t('Заявка на доступ'));
    ?>
    <div class="card wide-card">
        <?= back_link('login') ?>
        <h1><?= icon('userplus') ?><?= h(t('Заявка на доступ')) ?></h1>
        <p class="sub"><?= h(t('Заявку перевіряє адміністратор і ваш відповідальний. Дані зберігаються в зашифрованому вигляді.')) ?></p>
        <ol class="timeline">
            <li class="on"><?= h(t('Заявка')) ?></li><li><?= h(t('Перевірка')) ?></li><li><?= h(t('FIDO-ключ поштою')) ?></li><li><?= h(t('Реєстрація ключа')) ?></li><li><?= h(t('Доступ')) ?></li>
        </ol>
        <?php if ($errors): ?><div class="flash flash-err"><?= icon('alert') ?><span><?php foreach ($errors as $e) echo h($e) . '<br>'; ?></span></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?php foreach ($groups as $title => $keys): ?>
                <fieldset><legend><?= h($title) ?></legend><div class="grid2">
                <?php foreach ($keys as $k): [$label, $req] = $fields[$k]; ?>
                    <label><?= h($label) ?><?= $req ? ' <i class="req">*</i>' : '' ?><input type="text" name="<?= h($k) ?>" value="<?= h($vals[$k] ?? '') ?>" maxlength="200" <?= $req ? 'required' : '' ?>></label>
                <?php endforeach; ?>
                </div></fieldset>
            <?php endforeach; ?>
            <fieldset><legend><?= h(t('Документ')) ?></legend>
                <label class="drop"><?= icon('upload') ?><span><?= h(t('Фото військового квитка (JPG/PNG/WEBP, до 8 МБ). Метадані та геолокація будуть видалені.')) ?></span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
            </fieldset>
            <label class="hp">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            <input type="hidden" name="t" value="<?= time() ?>">
            <label class="check"><input type="checkbox" name="consent" value="1" required> <?= h(t('Погоджуюсь на обробку персональних даних для перевірки доступу')) ?></label>
            <button type="submit" class="btn primary lg"><?= icon('check') ?><?= h(t('Надіслати заявку')) ?></button>
        </form>
    </div>
    <?php
    render_page_end();
}

function page_status(): void {
    $app = null;
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ip = client_ip();
        if (rate_hit("status:$ip", 3600) > 20) {
            $error = t('Забагато запитів. Спробуйте пізніше.');
        } else {
            $app = q1('SELECT * FROM applications WHERE code_hash = ?', [app_code_hash(post('code'))]);
            if (!$app) {
                $error = t('Заявку з таким кодом не знайдено.');
                if (rate_count("status:$ip", 3600) > 10) ban_ip($ip, 60, t('Перебір кодів заявок'));
            }
        }
    }
    render_page_start(t('Статус заявки'));
    $order = ['new', 'approved', 'key_received', 'key_registered', 'key_sent', 'done'];
    ?>
    <div class="card narrow">
        <?= back_link('login') ?>
        <h1><?= icon('search') ?><?= h(t('Статус заявки')) ?></h1>
        <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
        <?php if ($app): $pos = array_search($app['status'], $order, true); ?>
            <?php if ($app['status'] === 'rejected'): ?>
                <div class="flash flash-err"><?= icon('x') ?><span><?= h(t('Заявку відхилено.')) ?></span></div>
            <?php else: ?>
                <ol class="progress">
                    <?php foreach ($order as $i => $st): ?><li class="<?= $i < $pos ? 'done' : ($i === $pos ? 'now' : '') ?>"><?= h(app_status_label($st)) ?></li><?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <p class="sub"><?= h(t('Оновлено: {0}', fmt_time((int)$app['updated_at']))) ?></p>
            <?php if ($app['note'] !== ''): ?><div class="note"><?= icon('message') ?><span><?= nl2br(h($app['note'])) ?></span></div><?php endif; ?>
            <?php if ($app['status'] === 'approved'): ?>
                <h3><?= h(t('Що потрібно зробити')) ?></h3>
                <ol class="todo">
                    <li><b><?= h(t('Придбайте FIDO2-ключ')) ?></b><br><?= nl2br(h(setting('key_instructions'))) ?></li>
                    <li><b><?= h(t('Відправте ключ Новою поштою')) ?></b>
                        <dl class="kv np">
                            <dt><?= h(t('Місто')) ?></dt><dd><?= h(setting('np_city') ?: '—') ?></dd>
                            <dt><?= h(t('Відділення')) ?></dt><dd><?= h(setting('np_branch') ?: '—') ?></dd>
                            <dt><?= h(t('Отримувач')) ?></dt><dd><?= h(setting('np_recipient') ?: '—') ?></dd>
                            <dt><?= h(t('Телефон')) ?></dt><dd><?= h(setting('np_phone') ?: '—') ?></dd>
                        </dl></li>
                    <li><?= h(t('У описі посилки вкажіть лише код заявки, без ПІБ та номера частини.')) ?></li>
                    <li><?= h(t('Після реєстрації ключ повернуть на вказане вами відділення. Якщо ви не вказали пошту, з вами зв’яжеться відповідальний.')) ?></li>
                </ol>
            <?php endif; ?>
            <?php if ($app['status'] === 'key_sent' && $app['ttn'] !== ''): ?>
                <div class="note"><?= icon('truck') ?><span><?= h(t('ТТН Нової пошти:')) ?> <b><?= h($app['ttn']) ?></b><br><?= h(t('Після отримання ключа увійдіть на сайт: логін повідомить відповідальний.')) ?></span></div>
            <?php endif; ?>
            <hr>
        <?php endif; ?>
        <form method="post">
            <label><?= h(t('Код заявки')) ?><input type="text" name="code" required maxlength="20" placeholder="XXXX-XXXX-XXXX" autocomplete="off" class="mono"></label>
            <button type="submit" class="btn primary wide"><?= icon('search') ?><?= h(t('Перевірити')) ?></button>
        </form>
    </div>
    <?php
    render_page_end();
}

/** Повторний вхід адміністратора після бездіяльності: пароль + 2FA (форма веде на його секретну адресу). */
function page_admin_reauth(array $idle): void {
    $u = q1('SELECT login FROM users WHERE id = ?', [$idle['user_id']]);
    render_page_start(t('Вхід адміністратора'));
    ?>
    <div class="auth-wrap">
        <div class="card auth">
            <div class="auth-icon admin"><?= icon('shield') ?></div>
            <h1><?= h(t('Вхід адміністратора')) ?></h1>
            <div class="flash flash-warn"><?= icon('clock') ?><span>
                <?= h(t('Сесію призупинено через бездіяльність. Завантаження, що вже йдуть, тривають — увійдіть знову паролем і кодом 2FA, інакше їх буде перервано.')) ?>
                <b class="countdown" data-countdown="<?= session_reauth_left($idle) ?>"></b>
            </span></div>
            <form method="post" action="<?= h(url('adm-' . cfg('admin_slug'))) ?>" autocomplete="off">
                <label><?= h(t('Логін')) ?><input type="text" name="login" required maxlength="64" autocomplete="username" value="<?= h($u['login'] ?? '') ?>"></label>
                <label><?= h(t('Пароль')) ?><input type="password" name="password" required autocomplete="current-password" autofocus></label>
                <label><?= h(t('Код з додатку (6 цифр) або резервний код')) ?><input type="text" name="code" required maxlength="20" inputmode="numeric" autocomplete="one-time-code" class="mono otp"></label>
                <button type="submit" class="btn primary wide lg"><?= icon('lock') ?><?= h(t('Увійти')) ?></button>
            </form>
        </div>
    </div>
    <?php
    render_page_end();
}
