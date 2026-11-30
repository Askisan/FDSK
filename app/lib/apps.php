<?php
defined('FDSK') || exit;

// Заявки на реєстрацію.

function app_statuses(): array {
    return [
        'new' => 'Нова — на перевірці',
        'approved' => 'Схвалено — очікуємо FIDO-ключ',
        'key_received' => 'Ключ отримано',
        'key_registered' => 'Ключ зареєстровано',
        'key_sent' => 'Ключ відправлено вам',
        'done' => 'Доступ активовано',
        'rejected' => 'Відхилено',
    ];
}

function app_status_label(string $s): string {
    return app_statuses()[$s] ?? $s;
}

function app_code_hash(string $code): string {
    return hmac_hex('appcode', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
}

function app_photo_path(string $name): string {
    if (!preg_match('/^[a-f0-9]{48}$/', $name)) throw new RuntimeException('Bad photo name');
    return storage_path('photos') . '/' . $name;
}

function app_delete(int $id): void {
    $a = q1('SELECT * FROM applications WHERE id = ?', [$id]);
    if (!$a) return;
    app_delete_photo($a);
    q('DELETE FROM applications WHERE id = ?', [$id]);
}

function app_delete_photo(array $a): void {
    if ($a['photo_file']) {
        $p = app_photo_path($a['photo_file']);
        if (is_file($p)) {
            file_put_contents($p, random_bytes(max(1, filesize($p))));
            unlink($p);
        }
        q('UPDATE applications SET photo_file = NULL WHERE id = ?', [$a['id']]);
    }
}

/** Хто може бачити заявку: адміністратор — усі, модератор — лише своєї команди. */
function app_visible_to(array $a, array $u): bool {
    if ($u['role'] === 'admin') return true;
    return $u['role'] === 'moderator' && (int)$a['moderator_id'] === (int)$u['id'];
}

/**
 * Перевіряє фото документа за вмістом і перекодовує його (видаляє EXIF, зокрема GPS-координати).
 * Повертає JPEG/PNG-байти.
 */
function process_id_photo(array $f): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('Завантажте фото військового квитка.');
    }
    if ($f['size'] > 8 * 1048576) throw new RuntimeException('Максимальний розмір фото — 8 МБ.');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException('Дозволено лише зображення JPG, PNG або WEBP.');
    }
    if ($info[0] > 8000 || $info[1] > 8000) throw new RuntimeException('Завелике зображення.');
    if (!function_exists('imagecreatefromstring')) {
        // Без GD зберігаємо як є (в зашифрованому вигляді)
        return file_get_contents($f['tmp_name']);
    }
    $img = @imagecreatefromstring(file_get_contents($f['tmp_name']));
    if (!$img) throw new RuntimeException('Не вдалося прочитати зображення.');
    // Зменшуємо до 2000 px по довшій стороні
    $w = imagesx($img);
    $hgt = imagesy($img);
    $scale = min(1, 2000 / max($w, $hgt));
    if ($scale < 1) {
        $nw = (int)($w * $scale);
        $nh = (int)($hgt * $scale);
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $hgt);
        imagedestroy($img);
        $img = $dst;
    }
    ob_start();
    imagejpeg($img, null, 88);
    imagedestroy($img);
    @unlink($f['tmp_name']);
    return ob_get_clean();
}

function app_detail_data(array $a): array {
    return dec_json($a['data_enc'], 'app');
}

function moderator_by_phone(?string $phone): ?array {
    if (!$phone) return null;
    return q1("SELECT * FROM users WHERE role = 'moderator' AND phone = ? AND status = 'active'", [$phone]);
}

function apply_fields(): array {
    return [
        'name' => ['ПІБ', true],
        'unit' => ['Військова частина (А1234)', true],
        'brigade' => ['Бригада / полк / батальйон', true],
        'platoon' => ['Рота / взвод', true],
        'idcard' => ['Номер військового квитка (АА123456)', true],
        'phone' => ['Ваш номер телефону', true],
        'resp_name' => ['ПІБ відповідального', true],
        'resp_phone' => ['Телефон відповідального', true],
        'email' => ['Ваша пошта (необов’язково)', false],
        'telegram' => ['Telegram (необов’язково)', false],
        'np_city' => ['Ваше місто для повернення ключа (Нова пошта)', true],
        'np_branch' => ['Відділення / поштомат Нової пошти', true],
    ];
}
