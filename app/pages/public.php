<?php
defined('FDSK') || exit;

function page_login(): void {
    if (current_user()) redirect(url('files'));
    render_page_start('Вхід');
    ?>
    <div class="card narrow">
        <h1>🔐 Вхід до сховища</h1>
        <p class="muted">Вхід можливий лише з апаратним FIDO2-ключем, виданим адміністратором.</p>
        <form id="fido-login" data-begin="<?= h(url('login_begin')) ?>" data-finish="<?= h(url('login_finish')) ?>">
            <label>Логін<input type="text" name="login" autocomplete="username" required maxlength="64" autofocus></label>
            <button type="submit" class="btn primary wide">🔑 Увійти з ключем</button>
            <div class="msg" role="status"></div>
        </form>
        <hr>
        <p class="links">
            <a href="<?= h(url('apply')) ?>">📝 Подати заявку на доступ</a> ·
            <a href="<?= h(url('status')) ?>">🔎 Перевірити статус заявки</a>
        </p>
    </div>
    <?php
    render_page_end();
}

function api_login_begin(): void {
    require_xhr();
    $in = json_in();
    $login = mb_substr(trim((string)($in['login'] ?? '')), 0, 64);
    if (rate_count('login:' . client_ip(), 900) >= setting_int('login_max_attempts')) {
        json_out(['ok' => false, 'error' => 'Забагато спроб. Спробуйте пізніше.'], 429);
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
    if (!$c) json_out(['ok' => false, 'error' => 'Час вийшов. Спробуйте ще раз.'], 400);
    $fail = function (string $why) {
        login_failed('fido', $why);
        json_out(['ok' => false, 'error' => 'Вхід не вдався. Перевірте логін і ключ.'], 403);
    };
    if (!$c['user_id']) $fail('невідомий логін');
    $rawId = (string)($in['credential']['rawId'] ?? '');
    $cred = q1('SELECT * FROM credentials WHERE cred_id = ? AND user_id = ?', [$rawId, $c['user_id']]);
    if (!$cred) $fail('ключ не належить користувачу #' . $c['user_id']);
    try {
        $count = wa_verify_assertion($in['credential'], $c['challenge_bin'], $cred);
    } catch (Throwable $e) {
        $fail('ключ #' . $cred['id'] . ': ' . $e->getMessage());
    }
    q('UPDATE credentials SET sign_count = ?, last_used_at = ? WHERE id = ?', [$count, time(), $cred['id']]);
    $u = q1('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
    if (!user_can_login($u)) {
        audit('login_denied', 'обліковий запис неактивний або термін доступу минув', $u);
        json_out(['ok' => false, 'error' => 'Доступ заблоковано або термін доступу закінчився. Зверніться до відповідального.'], 403);
    }
    session_create($u);
    // Перший вхід за заявкою — позначаємо доступ активованим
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
    if (current_user()) require_csrf();
    session_destroy_current();
    redirect(url('login'));
}

function api_heartbeat(): void {
    require_xhr();
    $u = current_user();
    if (!$u) json_out(['ok' => false, 'error' => 'auth', 'login' => url('login')], 401);
    require_csrf();
    $in = json_in();
    session_touch(!empty($in['active']));
    json_out(['ok' => true, 'announcements' => active_announcements()]);
}

/** Сторінку закрито або виконано перехід: navigator.sendBeacon (form-urlencoded, з CSRF). */
function api_leave(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;
    $s = current_session();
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
        render_page_start('Заявка');
        echo '<div class="card narrow"><h1>Подання заявок тимчасово закрито</h1><p><a href="' . h(url('login')) . '">← Назад</a></p></div>';
        render_page_end();
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (apply_fields() as $k => [$label, $req]) {
            $vals[$k] = mb_substr(post($k), 0, 200);
            if ($req && $vals[$k] === '') $errors[] = "Заповніть поле «{$label}».";
        }
        // Антибот: приховане поле та мінімальний час заповнення
        $t = (int)post('t');
        if (post('website') !== '' || $t === 0 || time() - $t < 5) $errors[] = 'Форму відхилено. Спробуйте ще раз.';
        if (!post('consent')) $errors[] = 'Потрібна згода на обробку персональних даних.';
        if ($vals['unit'] !== '' && !preg_match('/^[АA]\d{4}$/u', $vals['unit'])) $errors[] = 'Військова частина — у форматі А1234.';
        if ($vals['idcard'] !== '' && !preg_match('/^[А-ЯІЇЄҐ]{2}\d{6}$/u', mb_strtoupper($vals['idcard']))) $errors[] = 'Номер квитка — у форматі АА123456.';
        $phone = normalize_phone($vals['phone']);
        $respPhone = normalize_phone($vals['resp_phone']);
        if ($vals['phone'] !== '' && !$phone) $errors[] = 'Неправильний формат вашого телефону.';
        if ($vals['resp_phone'] !== '' && !$respPhone) $errors[] = 'Неправильний формат телефону відповідального.';
        if ($vals['email'] !== '' && !filter_var($vals['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Неправильна адреса пошти.';
        if (rate_count("apply:$ip", 86400) >= max(1, setting_int('apply_per_ip_per_day'))) $errors[] = 'Ліміт заявок з вашої адреси на сьогодні вичерпано.';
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
            audit('app_created', 'Заявка #' . db()->lastInsertId() . ($mod ? ' → модератор ' . $mod['login'] : ' — відповідального не знайдено (випадкова)'), ['id' => null, 'login' => 'guest']);
            render_page_start('Заявку подано');
            ?>
            <div class="card narrow">
                <h1>✅ Заявку подано</h1>
                <p>Ваш код заявки — <b>збережіть його</b>, він показується лише один раз:</p>
                <p class="code-big"><?= h($code) ?></p>
                <p>За цим кодом ви зможете перевірити статус і отримати подальші інструкції.</p>
                <p><a class="btn" href="<?= h(url('status')) ?>">🔎 Перевірити статус</a></p>
            </div>
            <?php
            render_page_end();
            return;
        }
    }
    render_page_start('Заявка на доступ');
    ?>
    <div class="card">
        <h1>📝 Заявка на доступ</h1>
        <p class="muted">Заявку перевіряє адміністратор і ваш відповідальний. Дані зберігаються в зашифрованому вигляді.</p>
        <?php if ($errors): ?><div class="flash flash-err"><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="grid2">
            <?php foreach (apply_fields() as $k => [$label, $req]): ?>
                <label><?= h($label) ?><?= $req ? ' *' : '' ?><input type="text" name="<?= h($k) ?>" value="<?= h($vals[$k] ?? '') ?>" maxlength="200" <?= $req ? 'required' : '' ?>></label>
            <?php endforeach; ?>
            <label class="span2">Фото військового квитка * (JPG/PNG/WEBP, до 8 МБ; метадані та геолокація будуть видалені)
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
            <label class="hp">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            <input type="hidden" name="t" value="<?= time() ?>">
            <label class="span2 check"><input type="checkbox" name="consent" value="1" required> Погоджуюсь на обробку персональних даних для перевірки доступу</label>
            <button type="submit" class="btn primary span2">📨 Надіслати заявку</button>
        </form>
        <p><a href="<?= h(url('login')) ?>">← Назад</a></p>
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
            $error = 'Забагато запитів. Спробуйте пізніше.';
        } else {
            $app = q1('SELECT * FROM applications WHERE code_hash = ?', [app_code_hash(post('code'))]);
            if (!$app) {
                $error = 'Заявку з таким кодом не знайдено.';
                if (rate_count("status:$ip", 3600) > 10) ban_ip($ip, 60, 'Перебір кодів заявок');
            }
        }
    }
    render_page_start('Статус заявки');
    echo '<div class="card narrow"><h1>🔎 Статус заявки</h1>';
    if ($error) echo '<div class="flash flash-err">' . h($error) . '</div>';
    if ($app) {
        echo '<p>Статус: <b>' . h(app_status_label($app['status'])) . '</b></p>';
        echo '<p class="muted">Оновлено: ' . h(fmt_time((int)$app['updated_at'])) . '</p>';
        if ($app['note'] !== '') echo '<div class="note">' . nl2br(h($app['note'])) . '</div>';
        if ($app['status'] === 'approved') {
            echo '<h3>Що потрібно зробити</h3><ol>';
            echo '<li>' . nl2br(h(setting('key_instructions'))) . '</li>';
            echo '<li>Відправте ключ Новою поштою:<div class="np">'
                . 'Місто: <b>' . h(setting('np_city') ?: '—') . '</b><br>'
                . 'Відділення: <b>' . h(setting('np_branch') ?: '—') . '</b><br>'
                . 'Отримувач: <b>' . h(setting('np_recipient') ?: '—') . '</b><br>'
                . 'Телефон: <b>' . h(setting('np_phone') ?: '—') . '</b></div></li>';
            echo '<li>У описі посилки вкажіть <b>лише код заявки</b>, без ПІБ та номера частини.</li>';
            echo '<li>Після реєстрації ключ повернуть на вказане вами відділення. Якщо ви не вказали пошту, з вами зв’яжеться відповідальний.</li>';
            echo '</ol>';
        }
        if ($app['status'] === 'key_sent' && $app['ttn'] !== '') {
            echo '<p>ТТН Нової пошти: <b>' . h($app['ttn']) . '</b></p>';
            echo '<p>Після отримання ключа увійдіть на сайт: логін повідомить відповідальний.</p>';
        }
    }
    ?>
    <form method="post">
        <label>Код заявки<input type="text" name="code" required maxlength="20" placeholder="XXXX-XXXX-XXXX" autocomplete="off"></label>
        <button type="submit" class="btn primary wide">Перевірити</button>
    </form>
    <p><a href="<?= h(url('login')) ?>">← Назад</a></p>
    </div>
    <?php
    render_page_end();
}
