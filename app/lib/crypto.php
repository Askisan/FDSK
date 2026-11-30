<?php
defined('FDSK') || exit;

// Ключ шифрування зберігається в app/config.php, окремо від сховища:
// копія лише каталогу сховища (БД + файли) без конфігу нічого не розкриває.

const FDSK_CHUNK = 1048576; // 1 МіБ відкритого тексту на блок

function master_key(): string {
    static $k = null;
    if ($k === null) {
        $k = base64_decode(cfg('key'), true);
        if ($k === false || strlen($k) !== 32) throw new RuntimeException('Invalid master key');
    }
    return $k;
}

function subkey(string $context): string {
    return hash_hmac('sha256', 'fdsk-subkey:' . $context, master_key(), true);
}

function hmac_hex(string $context, string $data): string {
    return hash_hmac('sha256', $data, subkey($context));
}

function enc_str(string $plain, string $context = 'data'): string {
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $ct = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $context, $nonce, subkey('aead'));
    return base64_encode($nonce . $ct);
}

function dec_str(?string $enc, string $context = 'data'): ?string {
    if ($enc === null || $enc === '') return null;
    $raw = base64_decode($enc, true);
    $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    if ($raw === false || strlen($raw) <= $n) return null;
    $p = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $n), $context, substr($raw, 0, $n), subkey('aead'));
    return $p === false ? null : $p;
}

function enc_json(array $data, string $context = 'data'): string {
    return enc_str(json_encode($data, JSON_UNESCAPED_UNICODE), $context);
}

function dec_json(?string $enc, string $context = 'data'): array {
    $p = dec_str($enc, $context);
    $d = $p === null ? null : json_decode($p, true);
    return is_array($d) ? $d : [];
}

/** Шифрує файл потоково (XChaCha20-Poly1305 secretstream). Повертає sha256 відкритого тексту. */
function encrypt_file(string $src, string $dst, string $aad): string {
    $in = fopen($src, 'rb');
    $out = fopen($dst, 'wb');
    if (!$in || !$out) throw new RuntimeException('Cannot open file for encryption');
    [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(subkey('files'));
    fwrite($out, $header);
    $hash = hash_init('sha256');
    $size = filesize($src);
    $read = 0;
    do {
        $chunk = fread($in, FDSK_CHUNK);
        if ($chunk === false) $chunk = '';
        $read += strlen($chunk);
        hash_update($hash, $chunk);
        $tag = $read >= $size ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, $aad, $tag));
    } while ($read < $size);
    fclose($in);
    fclose($out);
    @chmod($dst, 0600);
    return hash_final($hash);
}

/**
 * Розшифровує файл блоками. $onChunk(string $plain): bool — повертає false, щоб перервати.
 * Повертає true, якщо файл повністю розшифровано й передано.
 */
function decrypt_file(string $path, string $aad, callable $onChunk): bool {
    $in = fopen($path, 'rb');
    if (!$in) return false;
    $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, subkey('files'));
    $blk = FDSK_CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
    while (!feof($in)) {
        $ct = fread($in, $blk);
        if ($ct === '' || $ct === false) break;
        $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $ct, $aad);
        if ($res === false) { fclose($in); return false; }
        [$plain, $tag] = $res;
        if (!$onChunk($plain)) { fclose($in); return false; }
        if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) { fclose($in); return true; }
    }
    fclose($in);
    return false;
}

function encrypt_blob(string $plain, string $dst, string $aad): void {
    file_put_contents($dst, enc_str($plain, 'blob:' . $aad), LOCK_EX);
    @chmod($dst, 0600);
}

function decrypt_blob(string $path, string $aad): ?string {
    if (!is_file($path)) return null;
    return dec_str(file_get_contents($path), 'blob:' . $aad);
}
