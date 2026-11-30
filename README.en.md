<p align="center"><img src="assets/favicon.svg" width="72" alt=""></p>

<h1 align="center">FDSK — secure file vault</h1>

<p align="center"><a href="README.md">Українська</a> · <b>English</b></p>

FDSK is a closed file vault written in PHP for **ordinary shared hosting** (no VPS, no Composer, no third-party services).
Users sign in **only with a hardware FIDO2 key**; the administrator uses a password plus a 2FA code. Access is granted through a reviewed application, the way military systems do it.

![Sign-in](docs/screenshots/login.png)

## Features

| | |
|---|---|
| 🔑 **FIDO2 sign-in** | YubiKey, Token2, Feitian and other FIDO2 keys with a PIN. Users have no passwords. |
| 🛡️ **Administrator** | Secret sign-in URL + password + TOTP (Google Authenticator, Aegis, 2FAS) + one-time recovery codes. |
| 📝 **Applications** | Form with a military ID photo → review by a moderator/administrator → FIDO key by post → key registration → access. |
| 👥 **Moderators** | Responsible persons see only their own team's applications and users. Applications are matched to a moderator automatically by phone number. |
| ⚠️ **Random registrations** | If the responsible person's phone matches no moderator, the application is highlighted and deleted after 7 days. |
| 🏷 **Roles** | Groups with a name and color, like Discord roles. A person can have several roles; folder access is granted by role. |
| 🗂 **Folders with access rights** | Open to roles, to everyone, to a moderator's team, or to individual people. |
| 🔒 **Encryption** | Files, applications, photos and contacts are stored encrypted (XChaCha20-Poly1305). |
| ⏏️ **Download control** | A download is aborted if the user closes the page, signs out, is blocked or the session is ended. |
| ⏱ **Inactivity** | After 10 min without activity the session is paused. Downloads keep going for 20 more minutes — sign in again with the key within that time and they are not interrupted. |
| 📢 **Announcements** | Scheduled messages for signed-in users; those online see them without reloading. |
| 📜 **Oversight** | Audit log, online sessions with forced sign-out, IP bans, automatic ban for brute force. |
| 🌐 **Two languages** | Ukrainian and English, switchable in the interface. |
| 🔗 **Clean URLs** | `/login`, `/files`, `/admin/users` (with mod_rewrite; otherwise `index.php?r=...`). |

## Quick install

**Requires:** PHP 8.0+ with `pdo_sqlite`, `sodium`, `openssl`, `mbstring` (`gd` recommended), HTTPS, Apache/LiteSpeed (for nginx see the [rules](docs/en/INSTALL.md#nginx)).

1. Download the archive from [Releases](../../releases) and unpack it into the site directory.
2. Open `https://your-site/install`.
3. Enter the code from `app/install.key` (open it in your hosting file manager).
4. Fill in the administrator details and scan the QR code with a 2FA app.
5. Save the secret sign-in URL and the recovery codes.

Details: **[Installation](docs/en/INSTALL.md)**.

## Updating from 2.0.0

1. Download the new archive and **replace all files** on the host (including the hidden `.htaccess`). `app/config.php` and the storage are not in the archive — they stay untouched.
2. Sign in as administrator.
3. Open `https://your-site/upd` → **Next — update**. Done: `upd.php` deletes itself.

Details: **[Updating](docs/en/INSTALL.md#updating)**.

## Documentation

- [Installation & updates](docs/en/INSTALL.md)
- [Administrator guide](docs/en/ADMIN.md)
- [Moderator guide](docs/en/MODERATOR.md)
- [User guide](docs/en/USER.md)
- [Security: how it works](docs/en/SECURITY.md)

## Screenshots

| Administrator overview | Application |
|---|---|
| ![](docs/screenshots/overview.png) | ![](docs/screenshots/application.png) |
| **Roles** | **User roles** |
| ![](docs/screenshots/roles.png) | ![](docs/screenshots/user-roles.png) |
| **Files** | **Folders & access** |
| ![](docs/screenshots/files.png) | ![](docs/screenshots/folders.png) |

## License

[GNU GPL-3.0](LICENSE). The QR code library `assets/qrcode.js` is © Kazuhiko Arase, MIT.
