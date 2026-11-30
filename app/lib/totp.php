<?php
defined('FDSK') || exit;

// TOTP (RFC 6238): 6 цифр, крок 30 с, SHA1 — сумісно з Google Authenticator, Aegis, 2FAS, Microsoft Authenticator.

function base32_encode(string $bin): string {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function base32_decode(string $s): string {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bits = '';
    foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_new_secret(): string {
    return base32_encode(random_bytes(20));
}

function totp_code(string $secretB32, int $step): string {
    $key = base32_decode($secretB32);
    $h = hash_hmac('sha1', pack('J', $step), $key, true);
    $o = ord($h[19]) & 0x0f;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Повертає крок, на якому код дійсний (±1 крок на розсинхрон годинника), або null. */
function totp_verify(string $secretB32, string $code, int $lastStep = 0): ?int {
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return null;
    $now = intdiv(time(), 30);
    for ($d = -1; $d <= 1; $d++) {
        $step = $now + $d;
        if ($step <= $lastStep) continue; // захист від повторного використання коду
        if (hash_equals(totp_code($secretB32, $step), $code)) return $step;
    }
    return null;
}

function totp_uri(string $secretB32, string $account, string $issuer): string {
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
        . '?secret=' . $secretB32 . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

/** Резервні коди: показуються один раз, зберігаються лише хеші. */
function recovery_codes_generate(): array {
    $plain = [];
    for ($i = 0; $i < 8; $i++) $plain[] = random_code(2, 5);
    return $plain;
}

function recovery_codes_hash(array $plain): string {
    return json_encode(array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $plain));
}
