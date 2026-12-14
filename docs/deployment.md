# Deployment Guide

Mise En Place runs as two parts:

- The app on Laravel Cloud (recipes, Claude parsing, receipt rendering, passkey login).
- A small relay ([receipt-relay](https://github.com/ryantology/receipt-relay)) at home, next to the printer, reached through a Cloudflare Tunnel. The app sends finished receipt bytes to the relay over HTTPS.

Nothing at home accepts inbound connections, and nothing polls the app, so the app can hibernate when idle.

## 1. Laravel Cloud app

1. Create the application on Laravel Cloud from this repository and add the custom domain `mise-en-place.example.com`.
2. Create a new database for the app in your existing Postgres cluster (do not share a database with another app).
3. Set the environment variables (see `.env.example`):

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://mise-en-place.example.com
APP_KEY=<php artisan key:generate --show>
DB_CONNECTION=pgsql
DB_HOST=...
DB_PORT=...
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=...
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=mise-en-place@example.com
ANTHROPIC_API_KEY=...
```

`PASSKEYS_USER_HANDLE_SECRET` is optional and defaults to `APP_KEY`.

4. Build and deploy commands:

```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
```

5. Do not add queue workers or the scheduler. Mail is sent synchronously and printing happens inside the request, so the app can hibernate. The first request after hibernation is slower.

### Mail

Invites are emailed, so production needs a real mail provider. With `MAIL_MAILER=log` (the `.env.example` default), invite links are written to the application log instead of being sent. That is fine locally and not for production.

### Passkeys and the domain

Passkeys are tied to the hostname. Set `APP_URL` to `https://mise-en-place.example.com` before anyone registers a passkey. Changing the hostname later means everyone registers again.

### Migrations on live data

Avoid `php artisan migrate:rollback` against live data; move forward with `migrate --force` instead. Several migrations are one-way (for example, passwords stay nullable after a rollback), and a rollback drops whatever its batch created.

The recipes table migration was renamed to run before the print jobs migration. On a database that already has a recipes table it is skipped and never recorded, so `migrate:status` lists it as skipped and a rollback cannot drop that table.

## 2. First admin

There is no sign-up. Create the first admin from the console on the deployed app:

```bash
php artisan user:invite admin@example.com "Admin Name" --admin
```

This emails a single-use link (valid for 24 hours) and also prints it, so you can get in even if mail is not working yet. Open it, then set up a passkey. After that, admins invite other household members from the Users page. If someone loses a device, resend the invite (Users page, or the same command; add `--revoke-existing` to delete their old passkeys).

## 3. Import existing recipes (once)

Recipes move between installs as a JSON export, so nothing has to be copied onto the Cloud server.

1. Copy the old SQLite database off the old machine (for example with `scp`) to a checkout of this version of the app, then turn it into an export:

   ```bash
   php artisan recipes:export recipes.json --from=/path/to/old/database.sqlite
   ```

2. Sign in to the hosted app as an admin, open **Recipes**, choose **Import**, and pick `recipes.json`.

A recipe is skipped when one with the same source URL already exists, or, for a recipe without a URL, when a recipe with the same title and no URL exists. Importing twice therefore does not duplicate anything, and two saved recipes that share a source URL come back as one. The scraped page HTML is not exported (nothing uses it after a recipe is saved, and it is most of the file size), and print jobs and printers are not copied; add printers by hand (step 5).

**Export** on the Recipes page downloads the same format, which you can keep as a copy of your recipes (subject to the duplicate rule above). `php artisan recipes:import recipes.json` imports into the database of the install it runs in, and `--dry-run` previews the counts without saving. On Laravel Cloud, use the **Import** button: a file on your machine is not available to commands run there.

## 4. receipt-relay at home

The relay program, [receipt-relay](https://github.com/ryantology/receipt-relay), lives in its own repository. There are two ways to install it on the Raspberry Pi (or any always-on machine next to the printer).

### Option A: Setup link (recommended)

1. In the app, open **Printers**, choose **Add Printer**, and pick **Set up a new relay** (admins only). Enter the name and the relay URL you plan to expose (for example `https://receipt-printer.example.com`).
2. The app shows an install command. Run it on the machine connected to the printer. The command works once and expires after 15 minutes. If it expires, choose **New install command** on the printer.
3. The installer fetches a token from the app and installs and starts receipt-relay with it, so you do not copy a token by hand. When the installer finds no USB printer, or several, it asks you to set `RELAY_OUTPUT` in `/etc/receipt-relay/env` yourself. Set `RECEIPT_RELAY_INSTALL_URL` in the app's environment only if you host the installer script yourself.
4. Continue with [Tunnel and Cloudflare Access](#tunnel-and-cloudflare-access) below. The relay itself still listens on `127.0.0.1:8631`.

### Option B: Manual install

Use this if you prefer to configure the relay yourself. Then add the printer with **I already have a relay token** (step 5).

Install receipt-relay and give it a config: listen on `127.0.0.1:8631`, set a long random bearer token, and set the output target, either `tcp://127.0.0.1:9100` for a printer already exposed on 9100, or a USB device path such as `/dev/usb/lp0`. Run it as a systemd service. Then continue with [Tunnel and Cloudflare Access](#tunnel-and-cloudflare-access).

### Tunnel and Cloudflare Access

Both options need this.

1. Install `cloudflared` and create a named tunnel that routes `receipt-printer.example.com` to `http://127.0.0.1:8631`:

```yaml
tunnel: <tunnel-id>
credentials-file: /etc/cloudflared/<tunnel-id>.json

ingress:
  - hostname: receipt-printer.example.com
    service: http://127.0.0.1:8631
  - service: http_status:404
```

```bash
cloudflared tunnel route dns <tunnel-name> receipt-printer.example.com
cloudflared service install
```

2. In Cloudflare Zero Trust, create an Access application for `receipt-printer.example.com` with a Service Auth policy, and create a service token. Requests without the token's `CF-Access-Client-Id` and `CF-Access-Client-Secret` headers are rejected at Cloudflare's edge and never reach the Pi. Keep the token id and secret for the next step.

The relay still checks its own bearer token as well, so both the Access service token and the relay token are required.

## 5. Add the printer in the app

If you used the setup link in step 4, you already added the printer; add the Cloudflare Access values by choosing **Edit**. Otherwise, open **Printers** in the app and add a printer:

- Endpoint URL: `https://receipt-printer.example.com`
- Relay token: the bearer token from the relay config (skip this if you used a setup link)
- Cloudflare Access client ID and secret: from the service token
- Paper width (80mm or 58mm) and condensed text as needed

Secrets are encrypted at rest and never sent back to the browser. The Printers page shows whether each printer is online (checked when the page loads). Use **Test Print** to confirm the whole path works. If the Pi is offline, a print fails immediately with a clear message; nothing is queued.
