# Cloud Hosting with a Print Shim - Design

Date: 2026-11-30
Status: Approved

## Intent

Mise En Place currently has to run on a machine at home, on the same network as the printer. Running and setting it up means keeping a local environment going, and the deployment to the Raspberry Pi was never finished.

The goal is to move the app to Laravel Cloud and keep only a small, generic print shim at home. The cloud app does everything it does today (scraping, parsing with Claude, storing recipes, rendering receipts) and sends finished receipt bytes to the shim, which prints them. Because the app becomes public, it needs authentication, and the shim needs to be protected so nobody else can print.

The shim should be generic: someone else running their own copy of Mise En Place should be able to install it in front of their own ESC/POS printer.

## Current state

- Laravel 13 + Inertia + Vue app, SQLite, no authentication (every route is open; a `User` model exists but is unused).
- Printer: Epson TM-T88VI, USB only, plugged into an always-on Raspberry Pi. The Pi exposes it as a network printer on TCP port 9100.
- `ReceiptFormatterService::printToNetwork()` opens a `NetworkPrintConnector` to the printer's IP:port and prints synchronously. `PrintJob` records `completed` or `failed`.
- `Printer` model stores `name`, `ip_address`, `port`, `paper_width`, `condensed`, `is_default`.
- An earlier version (removed 2026-03-01) used a Node print agent that connected to the cloud app over WebSockets (Reverb). It was removed for simplicity.

## Goals

- The app runs on Laravel Cloud using the existing managed Postgres database.
- The app can hibernate when idle: nothing polls it and it runs no queue workers or scheduler.
- Printing works from anywhere: press Print, the receipt comes out at home, and the app reports success or failure in the same request.
- Login uses passkeys only. Just the owner and their household; no sign-up of any kind, only invites sent by an admin.
- Hostnames on `example.com` (managed in Cloudflare): the app at `mise-en-place.example.com`, the print shim at `receipt-printer.example.com`.
- Requests to the shim are blocked at Cloudflare's edge unless they carry valid credentials, so unauthenticated traffic never reaches the home network.
- The shim is a standalone, documented tool others can install for their own printer.

## Non-goals

- Multi-tenant hosting (other people signing up on this instance). Others run their own copy.
- Per-user ownership of recipes or printers. The household shares one library.
- Queueing or retrying prints while the Pi is offline. A print to an offline printer fails immediately with a clear message.
- Non-ESC/POS printers. "Different printer" means a different ESC/POS printer (for example 58mm paper), which the app already handles through `paper_width`.
- Password, magic-link, or social login.

## Anti-goals (would be a failure even if it works)

- Opening any inbound port on the home network.
- The Pi, or anything else, polling Laravel Cloud and preventing hibernation.
- Recipe-specific logic in the shim.
- A shim endpoint reachable from the internet without credentials.

## Approaches considered

### Shim on the Pi

- **A. Custom HTTP print shim (chosen).** One small program: accepts raw ESC/POS bytes over HTTP with a secret token and writes them to the printer. Easy to explain, easy for others to install, works with any ESC/POS printer.
- **B. CUPS/IPP behind the tunnel.** No custom code, but CUPS is fiddly to configure and lock down, PHP has no good IPP client, and it is harder for others to copy. Rejected.
- Polling or WebSocket designs (the Pi connects out to the app) were rejected because they keep the Laravel Cloud app awake. Exposing port 9100 directly through the tunnel was rejected because raw TCP has no authentication and Laravel Cloud cannot run `cloudflared access` as a client.

### App login

- **A. Login built into the app (chosen), passkeys only.** The app knows who is signed in and does not depend on an outside identity provider.
- **B. Cloudflare Access in front of the whole app.** Almost no auth code, but requires routing the app's domain through Cloudflare in front of Laravel Cloud, and the app cannot tell who is using it. Rejected.

## Design

### Architecture

```
 Browser ──HTTPS──> Laravel Cloud (Mise En Place, Postgres)
                          │
                          │ HTTPS POST receipt bytes
                          │ + Cloudflare Access service token headers
                          │ + shim bearer token
                          ▼
                Cloudflare edge (Access: service token required)
                          │  blocks anything without a valid token
                          ▼
                Cloudflare Tunnel (cloudflared on the Pi, outbound only)
                          │
                          ▼
                Print shim on the Pi (listens on localhost only)
                          │  TCP 9100 or USB device
                          ▼
                   Epson TM-T88VI
```

### Print shim (decided)

- Written in Go, distributed as a single static binary for linux/arm64 and linux/amd64 (plus a systemd unit and example config). Lives in its own repository so others can install it without cloning the app. *(Separate repo is the designer's call; see "Calls made".)*
- Listens on `127.0.0.1` only. The only way in is through `cloudflared`.
- Configured through a config file or environment variables:
  - listen address (default `127.0.0.1:8631`)
  - bearer token (required; shim refuses to start without one)
  - output target: `tcp://host:port` (for printers already exposed on 9100, as in the reference setup) or a device path such as `/dev/usb/lp0`
  - maximum request size (default 1 MB) and printer write timeout (default 10 s)
- Endpoints:
  - `POST /print` - body is raw ESC/POS bytes (`application/octet-stream`). Requires `Authorization: Bearer <token>` (constant-time comparison). Writes the bytes to the output target and responds `200` once the write completes. Errors: `401` bad or missing token, `413` too large, `502` printer unreachable, `504` printer write timed out, each with a short JSON `{ "error": "..." }`.
  - `GET /status` - requires the same token. Returns `{ "ok": true, "printer_reachable": bool, "version": "x.y.z" }`. Reachability means the TCP target accepts a connection or the device path exists and is writable.
- Prints are serialized (one at a time) so two simultaneous jobs never interleave on paper.
- The shim knows nothing about recipes. Line width, cuts, and formatting are already in the bytes the app sends.
- Logs one line per request (time, result, byte count); never logs the token or job contents.

### Cloudflare layer (decided)

- On the Pi, `cloudflared` runs a named tunnel that routes `receipt-printer.example.com` to the shim on localhost.
- A Cloudflare Access application covers that hostname with a Service Auth policy that requires a specific service token. Requests without valid `CF-Access-Client-Id` and `CF-Access-Client-Secret` headers are rejected at Cloudflare's edge and never reach the Pi.
- The shim's own bearer token is still required (defense in depth, and it protects people who deploy the shim without Access). For this deployment, both are required. The shim docs present Access as strongly recommended.

### App changes (decided)

**Printer model.** Replace `ip_address` and `port` with:
- `endpoint_url` - shim base URL, e.g. `https://receipt-printer.example.com`
- `shim_token` - encrypted cast
- `cf_access_client_id` - nullable
- `cf_access_client_secret` - nullable, encrypted cast

Keep `name`, `paper_width`, `condensed`, `is_default`. The Printers page form changes to match; secrets are write-only in the UI (never sent back to the browser).

**Rendering and sending.** `ReceiptFormatterService` renders receipts into a `DummyPrintConnector` (escpos-php's in-memory connector) and returns the bytes. A new `PrintShimClient` service sends them to `POST {endpoint_url}/print` with the bearer token and, when set, the Access headers, using Laravel's HTTP client with a timeout (about 15 seconds). Shim errors and connection failures become clear messages: "Printer is offline", "Printer did not respond", "Print shim rejected the credentials". `PrintJob` keeps its `completed` / `failed` states and stays synchronous.

**Printer status.** The Printers page shows online / offline per printer by calling the shim's `/status` when the page is viewed, loaded after the page renders so a slow or offline Pi does not delay the page. No background checks.

**Test print** works as today, through the shim.

**Chinese and Japanese text.** Recipes do contain it (one of the 20 current recipes has `肉燥饭` in its title), and the receipt code prints it as images using a system font that Laravel Cloud will not have. Bundle an open-licensed CJK font that covers Simplified Chinese, Traditional Chinese, and Japanese kana (for example Noto Sans CJK / Source Han Sans, SIL OFL) in the repo and point the renderer at it instead of searching the system. It adds several MB to the repo. *(Font choice is the designer's call.)*

### Authentication (decided)

- Use Laravel's first-party passkey support (`laravel/passkeys`) for WebAuthn registration and login. Passkeys are the only way to sign in; no password routes or fields are exposed (`users.password` becomes nullable).
- Every route except the login page and the passkey login/registration endpoints requires authentication.
- No sign-up of any kind. The only way in is an invite email sent by an admin.
- Users have an `is_admin` flag. The first admin is created from the console: `php artisan user:invite {email} {name} --admin` creates the user and emails them an invite. The command also prints the link, so the first admin can get in even if email is misconfigured. *(Printing the link is the designer's call.)*
- Admins have a small Users page: list household members, invite someone (email and name, sends the invite email), resend an invite, and remove a user. Non-admins cannot see it. Making someone an admin is only possible from the console. *(Designer's call, keeps the UI small.)*
- An invite link is single-use and expires after 24 hours. Opening a valid link signs the person in for passkey registration only. Invites are tracked in a table; the link is consumed when a passkey is successfully registered, so a cancelled or failed passkey prompt can be retried with the same link until it expires. *(Designer's call.)*
- Lost device: an admin resends the invite (Users page or the same console command), which invalidates any earlier unused links for that person. Existing passkeys are kept by default; "revoke existing passkeys" (a checkbox on the page, `--revoke-existing` on the command) deletes them, for a stolen device.
- Email is sent synchronously (no queue worker) through a transactional mail service configured with the standard `MAIL_*` environment variables. *(The provider, for example Resend or Postmark, is the designer's call; nothing in the app depends on which one.)*
- `laravel/passkeys` is the package to use. During planning, confirm its registration API supports this invite flow (most WebAuthn packages only register passkeys for an already signed-in user, which is why the link signs the person in first).
- Signed-in users can add more passkeys (phone, laptop) and remove passkeys from a small account page. Removing the last passkey is not allowed.
- Rate limiting on passkey login attempts.
- The relying party ID is `mise-en-place.example.com`, so passkeys registered in production only work on that hostname. It must be set before anyone registers a passkey; changing it later means everyone registers again.

### Hosting and data (decided)

- Laravel Cloud, using the existing managed Postgres cluster. Mise En Place gets its own database in that cluster so its tables cannot collide with another app's. *(Designer's call.)*
- Hibernation-friendly configuration: no queue workers, no scheduler, sessions and cache on the database (not the filesystem, which is ephemeral).
- First request after hibernation will be slower (cold start). Acceptable.
- The app is served at `mise-en-place.example.com` as a custom domain on Laravel Cloud.
- Existing recipes are copied once from the local SQLite file into Postgres. Print job history is not copied. Printers are re-added by hand, since their fields change.
- `ANTHROPIC_API_KEY`, mail credentials, and other secrets are set as Laravel Cloud environment variables.

### Docs (decided)

- Replace the Pi deployment and "Cloudflare tunnel for the app" instructions with: deploying the app to Laravel Cloud, and setting up the shim, tunnel, and Access service token on the Pi.
- Update `CLAUDE.md` (architecture, print data flow, Printer fields, auth, environment variables) and `README.md`.
- The shim repository gets its own README aimed at someone with a different printer.

## Left to the builder

- Exact Go project layout, HTTP library, and config file format.
- Exact error message wording and HTTP client timeout tuning.
- Layout of the login, invite, account, and Users pages, and the invite email (use existing shadcn-vue components).
- How the one-time SQLite to Postgres recipe copy is done (artisan command or a script), as long as it runs once and is repeatable in a dry run.
- Test coverage, following the project's testing philosophy: shim token checks and output errors, `PrintShimClient` error mapping, auth gating of routes, admin-only access to the Users page, invite link expiry and single use, CJK text still rendering with the bundled font.

## Calls made (for review)

- Shim lives in its own repository, written in Go as a single binary.
- Mise En Place gets its own database in the existing Postgres cluster.
- Shim requires its own bearer token even behind Cloudflare Access.
- Printer status is checked only when the Printers page is viewed.
- Invites are tracked in a table, consumed on successful passkey registration, and replaced by newer invites.
- The console invite command also prints the link.
- Admin status can only be granted from the console; the Users page covers invite, resend, and remove.
- A bundled Noto Sans CJK / Source Han Sans font for Chinese and Japanese text.
- Mail provider left open, configured through `MAIL_*` variables.
