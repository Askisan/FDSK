<?php
// Пошук фото, що належить анкеті.
// Нові анкети зберігають ім'я фото у полі "_photo"; для старих — пошук за ПІБ.
function fdsk_anon_photo(array $data): ?string {
    $photoDir = fdsk_dir('anon_photos');
    if (!empty($data['_photo'])) {
        $name = basename($data['_photo']);
        return is_file("$photoDir/$name") ? $name : null;
    }
    if (isset($data['ПІБ'])) {
        $cleanName = preg_replace('/[^а-яА-ЯіїєґІЇЄҐa-zA-Z0-9\s]/u', '', $data['ПІБ']);
        $cleanName = preg_replace('/\s+/', '_', trim($cleanName));
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if ($cleanName !== '' && is_file("$photoDir/$cleanName.$ext")) return "$cleanName.$ext";
        }
    }
    return null;
}
