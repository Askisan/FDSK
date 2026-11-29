<?php
require_once __DIR__ . '/inc/protect.php';
isBanned();

$maxAttempts = 3;
$usersDir = fdsk_dir('users');
$ip = getIP();

$showResetLink = false;
$adminHash = fdsk_admin_hash();

function fdsk_login(string $role, string $user): void {
    session_regenerate_id(true);
    $_SESSION['role'] = $role;
    $_SESSION['user'] = $user;
    fdsk_attempts(getIP(), null);
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = trim($_POST['password'] ?? '');

    if ($password !== '' && $adminHash !== '' && password_verify($password, $adminHash)) {
        fdsk_login('admin', 'admin');
    }

    if ($password !== '') {
        foreach (glob("$usersDir/*.pass") as $file) {
            $storedPass = trim(file_get_contents($file));
            if (fdsk_check_password($password, $storedPass)) {
                // Міграція: старий пароль у відкритому вигляді замінюємо хешем
                if (!fdsk_is_hashed($storedPass)) {
                    file_put_contents($file, password_hash($password, PASSWORD_DEFAULT), LOCK_EX);
                }
                $user = basename($file, '.pass');
                $logFile = fdsk_dir('logs') . "/{$user}.iplog";
                file_put_contents($logFile, $ip . "\n", FILE_APPEND | LOCK_EX);
                fdsk_login('user', $user);
            }
        }
    }

    // Лічильник зберігається на сервері, а не в сесії — видалення cookie його не скидає
    $attempts = fdsk_attempts($ip, 1);
    $showResetLink = true;

    if ($attempts >= $maxAttempts) {
        fdsk_attempts($ip, null);
        banUser('too many login attempts');
        http_response_code(403);
        exit("🚫 Занадто багато спроб. Вас заблоковано.");
    }

    $error = "❌ Невірний пароль. Спроба {$attempts} з {$maxAttempts}.";
}

if ($adminHash === '') {
    $warning = "⚠️ Пароль адміністратора не налаштовано: створіть inc/config.php (див. inc/config.example.php).";
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <title>🔐 Вхід</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login">
<div class="login-box">
    <h2>Вхід до системи</h2>
    <?php if (!empty($error)): ?>
        <div style="background:#300; color: #fff; padding:10px; border-radius:5px; margin-bottom:10px">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($warning)): ?>
        <div style="background:#330; color: #fff; padding:10px; border-radius:5px; margin-bottom:10px">
            <?= htmlspecialchars($warning) ?>
        </div>
    <?php endif; ?>
    <form method="POST">
        <input type="password" name="password" placeholder="Введіть пароль" required>
        <button type="submit">Увійти</button>
    </form>
    <?php if ($showResetLink): ?>
    <div style="margin-top: 15px;">
        <button type="button" onclick="location.href='anon_form.php'" style="
            display: inline-block;
            padding: 10px 20px;
            margin-top: 10px;
            background-color: #007e97;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;">
            ❓ Забули пароль?
        </button>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
