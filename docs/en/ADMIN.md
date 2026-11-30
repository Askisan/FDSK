# Administrator guide

[← Back to README](../../README.en.md) · [Українська](../uk/ADMIN.md)

## Signing in

- URL: `https://your-site/adm-xxxxxxxxxxxxxxxx` (issued at installation; also shown in **Settings**).
- Username + password + 6-digit app code. A recovery code can be used instead of the app code (each once).
- After 5 failed attempts within 15 min the IP is banned for 60 min; after 10 failed attempts the account is locked for 30 min.
- After 10 min of inactivity the session is paused: the site shows a sign-in form with your **password and 2FA code** (the administrator needs no FIDO key). Sign in within 20 min and your downloads are not interrupted.

## Roles

| Role | Sign-in | Can |
|---|---|---|
| Administrator | password + 2FA | everything |
| Moderator (responsible person) | FIDO key | their team's applications and users, files of their folders |
| User | FIDO key | files of permitted folders |

## Application flow

```
Application ─► Review ─► Approved ─► Key received ─► User + key ─► Key shipped ─► First sign-in
```

1. **The applicant** fills in the form at `/apply`: name, unit, sub-unit, ID number, phone, **responsible person's phone**, Nova Poshta branch for the return, ID photo. They get an application code `XXXX-XXXX-XXXX`.
2. **Automatic matching.** If the responsible person's phone matches a moderator's phone, the application goes to that moderator. Otherwise it is a **random registration**: it is highlighted under **Applications → Random** and deleted after 7 days (configurable). You can assign a moderator manually or delete it right away.
3. **Approval.** A moderator or you press **Approve**. Using the code at `/status`, the applicant sees which key to buy and which Nova Poshta branch to ship it to.
4. **Key received** — mark it when the parcel arrives.
5. **Create user** — username, moderator (prefilled from the application), access expiry. The user card opens.
6. **Register the key** — see below.
7. **Key shipped** — enter the tracking number. The applicant sees it on the status page. If they gave no email, their responsible person contacts them (the contact is shown in the application).
8. The user’s **first sign-in** automatically marks the application “Access activated” and (if enabled) deletes the ID photo.

## Registering a FIDO key

1. Insert the user’s key into your computer.
2. Open **Users → [user] → Register key**.
3. If the key has no PIN yet, the browser offers to set one. Give the PIN to the user **over a separate channel** (not in the parcel with the key) and ask them to change it.
4. Touch the key. The user’s status becomes “active”.

One key — one account. You can register several keys (primary and backup).

**Lost key:** delete it on the user card — all of the user’s sessions end immediately.

## Roles (groups)

Roles work like in Discord: a role has a name and a color, a person can have **several** roles, and folder access is granted to **roles**.

- **Roles → New role**: name (e.g. “HQ”, “Signals”, “2nd Company”), color (palette or custom), description.
- **Give a role to a person**:
  - when creating the account — click the chips you need in the “Roles” field;
  - on the user card — **+ Add role**; remove with **×** on the chip;
  - on the role page — **Add people** (Ctrl/Shift — several at once).
- **Open a folder to a role**: in the folder, click the role chip under “Open to roles”, or on the role page use **Open a folder**.
- A person sees a folder if they have **at least one** role with access (or the folder is open to everyone, to their team or to them personally).
- Removing a role revokes access immediately, including direct file links.
- Deleting a role removes it from all people and folders; the people and files remain.
- **Users**: filter by role above the table; roles are also shown in the moderator's team list.

## Folders & access

- **Folders & access → Create**.
- In a folder: **Open to roles** (the main way), **Open to all users**, **To a moderator's team** (the moderator and all their users) or **To an individual user**.
- With no access rules, only the administrator sees the folder.
- Files are encrypted on upload. Size is limited by the FDSK setting and by the host (`upload_max_filesize`).

## Sessions and downloads

| Event | What happens |
|---|---|
| User closed the tab / left the site | After 10 s the session ends and downloads are aborted. |
| No activity for 10 min | The session is **paused**: the interface is closed, downloads continue. The user sees the sign-in page with a countdown. |
| Signed in again with the key within 20 min | Downloads **continue** without interruption. |
| Did not sign in within 20 min | The session ends and downloads are aborted. |
| Signed out / you ended the session / blocked | Downloads are aborted immediately. |

All time limits are configurable in **Settings → Sessions**.

> The abort happens on the server. Data already in network buffers (usually a few MB) still reaches the user, but the browser marks the download as failed.

## Online

**Online** — who is on the site right now, from which IP, and whether the session is active. **End** — forced sign-out and download abort.

## Audit log

All sign-ins, failed attempts, application views, downloads (start, completion, abort with reason), access changes. Filters by user, action, IP. Suspicious events are highlighted. Records older than one year are deleted.

## Bans

- Automatic: for brute-forcing passwords/keys and application codes.
- Manual: IP + duration (0 — forever) + reason.
- You cannot ban your own IP.

## Announcements

Text + level (information / warning / critical) + display period. Only signed-in users see them; those online see them within ~15 s without reloading. Example: “Update from 22:00 to 23:00, interruptions possible”.

## Settings

| Section | Parameters |
|---|---|
| Registration | accept applications; per-IP limit; auto-delete random and rejected; delete photo after activation |
| Nova Poshta | where keys are sent; key requirements text |
| Sessions | inactivity (10 min); re-sign-in window (20 min); maximum length; sign out when the page is closed |
| Security | require key PIN; attempts before a ban; ban duration; maximum file size |

**Password & 2FA**: change the password, issue a new 2FA secret (the old one stays valid until you confirm the new one), new recovery codes.
