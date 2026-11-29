<?php
require_once __DIR__ . '/inc/protect.php';
require_once __DIR__ . '/inc/anon.php';
isBanned();

if (!fdsk_is_admin()) {
    banUser('anon_list without admin session');
    header('Location: banned.php');
    exit;
}

// Каталоги
$formDir = fdsk_dir('anon_forms');
$photoDir = fdsk_dir('anon_photos');
$files = glob($formDir . '/*.json');

// Обробка видалення
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_file'])) {
    $target = basename(trim($_POST['delete_file']));
    $targetPath = $formDir . '/' . $target;

    if (str_ends_with($target, '.json') && is_file($targetPath)) {
        $formData = json_decode(file_get_contents($targetPath), true) ?: [];
        $photo = fdsk_anon_photo($formData);
        unlink($targetPath);
        if ($photo) unlink("$photoDir/$photo");

        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    } else {
        echo '<div style="color:red; padding:10px;">❌ Файл не знайдено.</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <title>📋 Анонімні анкети</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login">
<div class="login-box">
    <h2>📋 Анонімні анкети</h2>
    <a href="index.php" style="text-decoration: none; color: #66ccff;">← Назад</a><br><br>

    <?php if (!$files): ?>
        <div style="color: grey;">Немає поданих анкет.</div>
    <?php else: ?>
        <?php foreach ($files as $file): ?>
            <?php
            $data = json_decode(file_get_contents($file), true) ?: [];
            $filename = basename($file);
            ?>
            <div style="background:#111; border:1px solid #333; padding:15px; border-radius:8px; margin-bottom:20px;">
                <b>📌 Подано:</b> <i><?= date("d.m.Y H:i", filemtime($file)) ?></i><br><br>
                <ul style="list-style: none; padding-left: 0; color: #ccc;">
                    <?php foreach ($data as $key => $value): if (str_starts_with((string)$key, '_')) continue; ?>
                        <li><b><?= htmlspecialchars($key) ?>:</b> <?= htmlspecialchars($value) ?></li>
                    <?php endforeach; ?>
                </ul>

                <?php $photo = fdsk_anon_photo($data); ?>
                <?php if ($photo): $photoUrl = 'anon_photo.php?f=' . rawurlencode($photo); ?>
                    <div style="margin-top:10px;"><b>📷 Фото:</b><br>
                        <img src="<?= htmlspecialchars($photoUrl) ?>" style="max-width:100%; max-height:300px; border:1px solid #444; margin-top:5px;">
                    </div>
                    <div style="margin-top:5px;"><a href="<?= htmlspecialchars($photoUrl) ?>&amp;download=1" style="color:#66ccff;">⬇️ Завантажити фото</a></div>
                <?php else: ?>
                    <div style="color: #777;">(Фото не знайдено)</div>
                <?php endif; ?>

                <form method="POST" onsubmit="return confirm('Видалити цю анкету разом з фото?')" style="margin-top:10px;">
                    <input type="hidden" name="delete_file" value="<?= htmlspecialchars($filename) ?>">
                    <button type="submit" style="background:#a00; color:#fff; border:none; padding:6px 10px; border-radius:4px;">🗑 Видалити</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>
