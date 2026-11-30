<?php
defined('FDSK') || exit;

// Мінімальна серверна реалізація WebAuthn / FIDO2 без зовнішніх бібліотек.
// Підтримувані алгоритми: ES256 (-7), EdDSA/Ed25519 (-8), RS256 (-257).

const WA_ES256 = -7;
const WA_EDDSA = -8;
const WA_RS256 = -257;

// ---------- CBOR ----------

function cbor_decode(string $data, int &$off = 0, int $depth = 0) {
    if ($depth > 16) throw new RuntimeException('CBOR too deep');
    if ($off >= strlen($data)) throw new RuntimeException('CBOR truncated');
    $ib = ord($data[$off++]);
    $mt = $ib >> 5;
    $ai = $ib & 0x1f;
    if ($mt === 7) {
        switch ($ai) {
            case 20: return false;
            case 21: return true;
            case 22: case 23: return null;
            case 25: $off += 2; return 0.0;
            case 26: $v = unpack('G', substr($data, $off, 4))[1]; $off += 4; return $v;
            case 27: $v = unpack('E', substr($data, $off, 8))[1]; $off += 8; return $v;
            default: throw new RuntimeException('CBOR unsupported simple');
        }
    }
    $len = cbor_arg($data, $off, $ai);
    switch ($mt) {
        case 0: return $len;
        case 1: return -1 - $len;
        case 2:
        case 3:
            if ($len > strlen($data) - $off) throw new RuntimeException('CBOR truncated string');
            $s = substr($data, $off, $len);
            $off += $len;
            return $s;
        case 4:
            if ($len > 1000) throw new RuntimeException('CBOR array too big');
            $a = [];
            for ($i = 0; $i < $len; $i++) $a[] = cbor_decode($data, $off, $depth + 1);
            return $a;
        case 5:
            if ($len > 1000) throw new RuntimeException('CBOR map too big');
            $m = [];
            for ($i = 0; $i < $len; $i++) {
                $k = cbor_decode($data, $off, $depth + 1);
                if (!is_int($k) && !is_string($k)) throw new RuntimeException('CBOR bad key');
                $m[$k] = cbor_decode($data, $off, $depth + 1);
            }
            return $m;
        case 6:
            return cbor_decode($data, $off, $depth + 1);
    }
    throw new RuntimeException('CBOR bad type');
}

function cbor_arg(string $data, int &$off, int $ai): int {
    if ($ai < 24) return $ai;
    $n = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$ai] ?? 0;
    if ($n === 0) throw new RuntimeException('CBOR indefinite length not supported');
    if ($off + $n > strlen($data)) throw new RuntimeException('CBOR truncated');
    $b = substr($data, $off, $n);
    $off += $n;
    $v = 0;
    for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($b[$i]);
    if ($v < 0) throw new RuntimeException('CBOR int overflow');
    return $v;
}

// ---------- DER / COSE ----------

function der_len(int $l): string {
    if ($l < 128) return chr($l);
    $b = ltrim(pack('N', $l), "\0");
    return chr(0x80 | strlen($b)) . $b;
}

function der(int $tag, string $content): string {
    return chr($tag) . der_len(strlen($content)) . $content;
}

function der_uint(string $bin): string {
    $bin = ltrim($bin, "\0");
    if ($bin === '' || (ord($bin[0]) & 0x80)) $bin = "\0" . $bin;
    return der(0x02, $bin);
}

function pem(string $der): string {
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** COSE_Key → [alg, public_key_string] */
function cose_to_key(array $k): array {
    $kty = $k[1] ?? null;
    $alg = $k[3] ?? null;
    if ($kty === 2 && $alg === WA_ES256) {
        if (($k[-1] ?? null) !== 1 || strlen($k[-2] ?? '') !== 32 || strlen($k[-3] ?? '') !== 32) throw new RuntimeException('Bad EC2 key');
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
        return [WA_ES256, pem($spki)];
    }
    if ($kty === 1 && $alg === WA_EDDSA) {
        if (($k[-1] ?? null) !== 6 || strlen($k[-2] ?? '') !== 32) throw new RuntimeException('Bad OKP key');
        return [WA_EDDSA, base64_encode($k[-2])];
    }
    if ($kty === 3 && $alg === WA_RS256) {
        $n = $k[-1] ?? '';
        $e = $k[-2] ?? '';
        if (strlen($n) < 256) throw new RuntimeException('RSA key too small');
        $rsa = der(0x30, der_uint($n) . der_uint($e));
        $algId = der(0x30, der(0x06, hex2bin('2a864886f70d010101')) . "\x05\x00");
        return [WA_RS256, pem(der(0x30, $algId . der(0x03, "\x00" . $rsa)))];
    }
    throw new RuntimeException('Unsupported key type');
}

// ---------- параметри RP ----------

function wa_rp_id(): string {
    return parse_url(base_url(), PHP_URL_HOST);
}

function wa_origin(): string {
    $u = parse_url(base_url());
    $default = ($u['scheme'] === 'https') ? 443 : 80;
    return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) && (int)$u['port'] !== $default ? ':' . $u['port'] : '');
}

function wa_uv(): string {
    return setting('uv_required') === '1' ? 'required' : 'preferred';
}

// ---------- реєстрація ключа ----------

function wa_registration_options(array $user, string $challenge, array $exclude): array {
    return [
        'challenge' => b64u($challenge),
        'rp' => ['id' => wa_rp_id(), 'name' => cfg('site_name', 'FDSK')],
        'user' => ['id' => $user['webauthn_handle'], 'name' => $user['login'], 'displayName' => $user['display_name'] ?: $user['login']],
        'pubKeyCredParams' => [
            ['type' => 'public-key', 'alg' => WA_ES256],
            ['type' => 'public-key', 'alg' => WA_EDDSA],
            ['type' => 'public-key', 'alg' => WA_RS256],
        ],
        'timeout' => 120000,
        'attestation' => 'none',
        'authenticatorSelection' => [
            'authenticatorAttachment' => 'cross-platform',
            'residentKey' => 'discouraged',
            'requireResidentKey' => false,
            'userVerification' => wa_uv(),
        ],
        'hints' => ['security-key'],
        'excludeCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => $id], $exclude),
    ];
}

function wa_check_client_data(string $cdj, string $type, string $challenge): void {
    $cd = json_decode($cdj, true);
    if (!is_array($cd)) throw new RuntimeException('Bad clientDataJSON');
    if (($cd['type'] ?? '') !== $type) throw new RuntimeException('Wrong ceremony type');
    if (!hash_equals(b64u($challenge), (string)($cd['challenge'] ?? ''))) throw new RuntimeException('Challenge mismatch');
    if (($cd['origin'] ?? '') !== wa_origin()) throw new RuntimeException('Origin mismatch: ' . ($cd['origin'] ?? ''));
    if (!empty($cd['crossOrigin'])) throw new RuntimeException('Cross-origin not allowed');
}

function wa_parse_auth_data(string $ad): array {
    if (strlen($ad) < 37) throw new RuntimeException('authData too short');
    $r = [
        'rpIdHash' => substr($ad, 0, 32),
        'flags' => ord($ad[32]),
        'signCount' => unpack('N', substr($ad, 33, 4))[1],
    ];
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $r['rpIdHash'])) throw new RuntimeException('rpId mismatch');
    if (!($r['flags'] & 0x01)) throw new RuntimeException('User not present');
    if (wa_uv() === 'required' && !($r['flags'] & 0x04)) throw new RuntimeException('User not verified (PIN)');
    if ($r['flags'] & 0x40) {
        $off = 37;
        $r['aaguid'] = bin2hex(substr($ad, $off, 16));
        $off += 16;
        $len = unpack('n', substr($ad, $off, 2))[1];
        $off += 2;
        if ($len < 16 || $len > 1023) throw new RuntimeException('Bad credential id');
        $r['credId'] = substr($ad, $off, $len);
        $off += $len;
        $r['coseKey'] = cbor_decode($ad, $off);
    }
    return $r;
}

/** Перевіряє відповідь navigator.credentials.create(). */
function wa_verify_registration(array $resp, string $challenge): array {
    $cdj = b64u_dec((string)($resp['response']['clientDataJSON'] ?? ''));
    wa_check_client_data($cdj, 'webauthn.create', $challenge);
    $off = 0;
    $att = cbor_decode(b64u_dec((string)($resp['response']['attestationObject'] ?? '')), $off);
    if (!is_array($att) || !isset($att['authData'])) throw new RuntimeException('Bad attestationObject');
    $ad = wa_parse_auth_data($att['authData']);
    if (empty($ad['credId']) || !is_array($ad['coseKey'] ?? null)) throw new RuntimeException('No attested credential');
    if (!hash_equals($ad['credId'], b64u_dec((string)($resp['rawId'] ?? '')))) throw new RuntimeException('rawId mismatch');
    [$alg, $pk] = cose_to_key($ad['coseKey']);
    return ['cred_id' => b64u($ad['credId']), 'alg' => $alg, 'public_key' => $pk, 'sign_count' => $ad['signCount'], 'aaguid' => $ad['aaguid']];
}

// ---------- вхід ----------

function wa_login_options(string $challenge, array $credIds): array {
    return [
        'challenge' => b64u($challenge),
        'rpId' => wa_rp_id(),
        'timeout' => 120000,
        'userVerification' => wa_uv(),
        'hints' => ['security-key'],
        'allowCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => $id], $credIds),
    ];
}

/** Перевіряє відповідь navigator.credentials.get(). Повертає новий signCount. */
function wa_verify_assertion(array $resp, string $challenge, array $cred): int {
    $cdj = b64u_dec((string)($resp['response']['clientDataJSON'] ?? ''));
    wa_check_client_data($cdj, 'webauthn.get', $challenge);
    $adRaw = b64u_dec((string)($resp['response']['authenticatorData'] ?? ''));
    $ad = wa_parse_auth_data($adRaw);
    $sig = b64u_dec((string)($resp['response']['signature'] ?? ''));
    $signed = $adRaw . hash('sha256', $cdj, true);
    $alg = (int)$cred['alg'];
    if ($alg === WA_EDDSA) {
        $ok = strlen($sig) === 64 && sodium_crypto_sign_verify_detached($sig, $signed, base64_decode($cred['public_key']));
    } elseif ($alg === WA_ES256 || $alg === WA_RS256) {
        $ok = openssl_verify($signed, $sig, $cred['public_key'], OPENSSL_ALGO_SHA256) === 1;
    } else {
        $ok = false;
    }
    if (!$ok) throw new RuntimeException('Bad signature');
    $stored = (int)$cred['sign_count'];
    $new = (int)$ad['signCount'];
    if (($new !== 0 || $stored !== 0) && $new <= $stored) {
        throw new RuntimeException('Signature counter did not increase — possible cloned key');
    }
    return $new;
}

/** Фіктивні ідентифікатори для неіснуючих логінів, щоб не розкривати, які логіни існують. */
function wa_fake_cred_ids(string $login): array {
    return [b64u(substr(hash_hmac('sha256', 'fake:' . mb_strtolower($login), subkey('fake'), true), 0, 32))];
}
