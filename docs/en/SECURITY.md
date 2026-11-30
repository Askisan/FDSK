# Security: how it works

[← Back to README](../../README.en.md) · [Українська](../uk/SECURITY.md)

## Authentication

**Users and moderators — FIDO2/WebAuthn.**

- Verification is implemented without third-party libraries: CBOR/COSE parsing, ES256, EdDSA (Ed25519) and RS256 signatures.
- Checked: ceremony type, one-time challenge (5 min), origin, rpId hash, user presence (UP) and PIN (UV) flags.
- **Signature counter**: if it does not increase, sign-in is rejected as a possibly cloned key.
- Identical responses for existing and non-existing usernames (fake credential IDs) — usernames cannot be enumerated.
- One key cannot be registered to two accounts.

**Administrator — password + TOTP.**

- Secret sign-in URL (`/adm-<16 hex>`); every other address returns 404.
- `password_hash` (bcrypt/argon2 depending on PHP), automatic rehash.
- TOTP (RFC 6238), ±30 s window, **code reuse is rejected**.
- 8 recovery codes, only hashes are stored.
- The password is always verified, even for an unknown username (constant response time).

## Sessions

- The cookie holds only a random 256-bit token; the database stores its SHA-256.
- Cookie `__Host-fdsk_sid`: `Secure`, `HttpOnly`, `SameSite=Strict`, no domain.
- Bound to the browser (User-Agent): a stolen cookie does not work in another browser.
- Session states: active → paused (inactivity) → ended. Signing in again after inactivity creates a new session that inherits the old session’s downloads.
- Page presence: a heartbeat every 15 s (Web Worker, not throttled in background tabs) + `sendBeacon` when the page closes.

## Web attack protection

| Attack | Protection |
|---|---|
| CSRF | token in every form and JSON request; JSON API requires a custom header; `SameSite=Strict` |
| XSS | all output escaped; Content-Security-Policy without `unsafe-inline`; JS strings only via data attributes |
| Clickjacking | `X-Frame-Options: DENY`, `frame-ancestors 'none'` |
| SQL injection | PDO prepared statements only |
| Brute force | per-IP limits → temporary ban; administrator account lockout |
| IP spoofing | only `REMOTE_ADDR` is used (proxy headers only when explicitly allowed) |
| Installation hijacking | installation key from a file only the hosting owner can read |
| Direct file access | service directories blocked by `.htaccess`; every PHP file checks the `FDSK` constant |

Other headers: HSTS, `Referrer-Policy: no-referrer`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, `Permissions-Policy`, `X-Robots-Tag: noindex`.

## Data

- **Files**: stream-encrypted (libsodium `secretstream` XChaCha20-Poly1305, 1 MiB blocks), stored under random names, plaintext SHA-256 recorded. Overwritten with random data on deletion.
- **Applications, contacts, 2FA secret**: XChaCha20-Poly1305 AEAD.
- **ID photos**: validated by content, re-encoded (removes EXIF/GPS), encrypted, deleted once access is activated.
- **Encryption key** — in `app/config.php`, separate from storage. A copy of the storage without the config reveals nothing.
- Auto-deletion: random registrations — 7 days, rejected applications — 30 days, audit log — 1 year.

## Limitations

- Anyone with hosting access (panel/FTP) also has access to the encryption key. Protect the hosting account with 2FA.
- Download aborts happen on the server; data already in network buffers (usually a few MB) still reaches the client, but the file is incomplete.
- Key attestation is not verified: the process guarantees that the key is hardware (it physically passes through the administrator).
- SQLite handles tens to hundreds of concurrent users — enough for a unit.

## Reporting a vulnerability

Do not open a public issue. Contact the repository owner privately via GitHub.
