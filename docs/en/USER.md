# User guide

[← Back to README](../../README.en.md) · [Українська](../uk/USER.md)

## Getting access

1. Open `https://your-site/apply` and fill in the application:
   - full name, military unit (`А1234`), brigade/regiment/battalion, company/platoon;
   - military ID number (`АА123456`), your phone;
   - **responsible person’s name and phone** — this number routes the application to your commander. A typo means nobody sees it;
   - city and Nova Poshta branch to return the key to;
   - photo of your military ID (metadata and geolocation are removed automatically).
2. **Save the application code** `XXXX-XXXX-XXXX` — it is shown only once.
3. Check the status at `https://your-site/status`.

## After approval

The status page shows instructions:

1. **Buy a FIDO2 key** — e.g. YubiKey 5 / Security Key, Token2, Feitian. New, in its factory packaging.
2. **Ship the key via Nova Poshta** to the branch shown. In the parcel description write **only the application code** — no name or unit number.
3. The administrator registers the key and ships it back. The tracking number appears on the status page.
4. Your responsible person tells you the username and the key PIN.

## Signing in

1. `https://your-site/login` → username → **Sign in with key**.
2. Insert the key into USB (or hold it to the phone via NFC).
3. Enter the key PIN and touch the key.

Chrome, Edge, Firefox and Safari on desktop and mobile are supported.

## Downloading files

- **Files** → choose a folder → **Download**.
- Keep the site page open while a file downloads: closing the page or signing out aborts the download.
- If you do nothing for **10 minutes**, the session is paused. Large downloads keep going for **20 more minutes** — sign in again with your key and they are not interrupted. If you don’t, the download is aborted.
- A warning appears a minute before the pause — just move the mouse.

## Security

- Never hand over your key or reveal the PIN.
- You can change the PIN in the key settings (Windows: Settings → Accounts → Sign-in options → Security key; or the vendor app, e.g. Yubico Authenticator).
- Lost your key? Tell your responsible person right away: it will be blocked.
- After 5 failed sign-in attempts your IP address is temporarily blocked.
