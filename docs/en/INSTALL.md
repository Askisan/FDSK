# Installation & updates

[← Back to README](../../README.en.md) · [Українська](../uk/INSTALL.md)

## 1. Requirements

| What | Why |
|---|---|
| PHP 8.0 or newer | application language |
| `pdo_sqlite` extension | database (no separate DB server needed) |
| `sodium` extension | encryption of files and data |
| `openssl` extension | FIDO key signature verification |
| `mbstring` extension | text handling |
| `gd` extension (recommended) | strips EXIF and geolocation from ID photos |
| **HTTPS** | browsers refuse to use FIDO keys without it |
| Apache or LiteSpeed with `.htaccess` | blocks service directories; for nginx see [below](#nginx) |
| `mod_rewrite` (recommended) | clean URLs: `/login`, `/files` |

Most shared hosts (cPanel, Hostinger, Plesk and similar) provide all of this. The PHP version and extensions can usually be enabled in the hosting control panel.

## 2. Upload the files

1. Download `FDSK-x.y.z.zip` from [Releases](../../../releases).
2. Unpack it into the site directory — usually `public_html/` or a subdomain such as `vault.example.com`.
3. Make sure PHP can write to `app/` (true by default on most hosts).

Layout after unpacking:

```
public_html/
├── index.php        ← single entry point
├── install.php      ← installation wizard (deletes itself)
├── upd.php          ← update wizard (removed automatically on a fresh install)
├── .htaccess        ← access rules and clean URLs
├── assets/          ← styles, scripts
└── app/             ← code (blocked from the browser)
```

## 3. Installation wizard

Open `https://your-site/install` (or `/install.php`).

**Step 1 — checks and details**

- The wizard checks PHP, extensions, HTTPS, write access and whether `mod_rewrite` works. Red items must be fixed.
- **Installation key.** The wizard creates `app/install.key`. Open it in your hosting file manager or via FTP and paste the code into the form. This stops a stranger from hijacking the installation by opening `install.php` before you.
- **Site address** — exactly as users will open it (with `https://`). FIDO keys are bound to this domain: if the domain changes, keys must be registered again.
- **Storage directory** — where the database and encrypted files live. The wizard suggests a directory **outside** `public_html` (e.g. `/home/user/fdsk_storage`) — the best option.
- **Administrator username and password** — the password must be at least 12 characters.

**Step 2 — two-factor authentication**

- Scan the QR code with an app: Google Authenticator, Aegis, 2FAS, Microsoft Authenticator.
- Enter the 6-digit code. If it does not match, make sure the phone uses automatic time.

**Done**

The wizard shows:

1. **The secret administrator sign-in URL** — `https://your-site/adm-xxxxxxxxxxxxxxxx`. There is no other sign-in URL for the administrator. Save it.
2. **8 recovery codes** — each can be used once instead of the phone code. Store them offline (paper, safe).

`install.php` deletes itself. If the host does not allow that, delete it manually.

## 4. First configuration

1. Sign in at the secret URL.
2. **Settings → Nova Poshta**: city, branch, recipient, phone — where applicants will send their FIDO keys.
3. **Users → Create**: add moderators (responsible persons) with their phone numbers and register FIDO keys for them.
4. **Folders & access**: create folders and grant access.
5. Give people the site address — they apply at `/apply`.

More: [Administrator guide](ADMIN.md).

## nginx

nginx ignores `.htaccess`. Add this to the site configuration (adjust `/` if FDSK lives in a subdirectory):

```nginx
location ~ ^/(app|fdsk_storage)(/|$) { return 404; }
location ~ /\.                     { return 404; }
location = /install { rewrite ^ /install.php last; }
location = /upd     { rewrite ^ /upd.php last; }
location ~ \.php$ {
    if ($uri !~ ^/(index|install|upd)\.php$) { return 404; }
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;   # your PHP-FPM socket
    fastcgi_buffering off;                     # so download aborts take effect promptly
}
location / { try_files $uri $uri/ /index.php?$query_string; }
```

The wizard itself checks whether `app/` is blocked and warns you if it is not.

## Updating

Example: from 2.0.0 to 2.1.0.

1. **Back up** (recommended): the storage directory and `app/config.php`.
2. **Replace the files.** Unpack the new archive and upload **all** files to the host, overwriting, including the hidden `.htaccess` (FileZilla: Server → Force showing hidden files). `app/config.php` and the storage are not in the archive — they stay unchanged.
3. **Sign in as administrator** at your secret address. A yellow “Finish the update” banner appears on the dashboard.
4. **Open `https://your-site/upd`** (or click the link in the banner). The wizard shows the current and new version, what's new and what will be done.
5. Press **Next — update**. The database structure is upgraded (data, files, keys and users are not changed), the version is recorded, and `upd.php` and `install.php` delete themselves.

Good to know:

- The site works right after replacing the files — the database is upgraded automatically on first load. `upd.php` records the version and cleans up service files.
- `upd.php` opens only for the administrator. Everyone else just sees a request to sign in.
- If the host does not allow deleting `upd.php`, the wizard says so — delete it manually.
- If you upload older files over a newer version, the wizard refuses to update.

## Backups

You need **both together**:

- the storage directory (`fdsk.sqlite` database and encrypted files);
- `app/config.php` (it holds the encryption key).

A copy of the storage cannot be decrypted without `config.php` — by design. Keep them in separate places.

## Moving to another domain

FIDO keys are bound to the domain. After changing it: update `base_url` in `app/config.php` and re-register keys for all users.

## Troubleshooting

| Problem | Fix |
|---|---|
| “FIDO keys work only over HTTPS” | Enable SSL (Let’s Encrypt) in the hosting panel. |
| `/login` returns 404 | `mod_rewrite` is not working. The site still works via `index.php?r=login`. Or ask the host to enable `mod_rewrite` and set `'pretty_urls' => true` in `app/config.php`. |
| “The app/ directory is reachable from the browser” | The server ignores `.htaccess` — you need `AllowOverride All` or the nginx rules. |
| Large files fail to upload | Raise `upload_max_filesize` and `post_max_size` in the host’s PHP settings. |
| The 2FA code does not match | The phone must use automatic time. You can enter a recovery code instead. |
| Lost the 2FA phone | Sign in with a recovery code → **Settings → Password & 2FA → New 2FA secret**. |
| Behind Cloudflare / a proxy, logs show the proxy IP | In `app/config.php` set `'trust_proxy_header' => 'HTTP_CF_CONNECTING_IP'` (only if the site is reachable **exclusively** through that proxy). |
