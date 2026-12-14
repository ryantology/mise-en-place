# Relay setup link implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let an admin add a printer and get a one-line receipt-relay install command that hands the relay its token through a single-use setup link.

**Architecture:** A `RelaySetupLink` model stores hashed, expiring, single-use codes per printer. `RelaySetupService` issues links (and app-generated tokens) and redeems codes inside a locked transaction. A public `POST /relay-setup/{code}` endpoint returns the token. `PrinterController` gains a "generate" mode on create, a "New install command" action, and token rotation when an app-generated printer's endpoint changes. The Printers page shows the command once, from flash data.

**Tech Stack:** Laravel 13, Inertia v3, Vue 3, shadcn-vue, Tailwind 4, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-14-relay-setup-link-design.md`

## Global Constraints

- Setup code: 40 random URL-safe characters (`Str::random(40)`), stored only as `hash('sha256', $code)`. Expiry 15 minutes. Single use. Issuing a link voids the printer's earlier unused links.
- App-generated relay token: 48 characters (`Str::random(48)`), stored in the existing encrypted `shim_token`.
- Only admins (`can:admin` / `Gate::allows('admin')`) create setup links or use generate mode.
- Endpoint: `POST /relay-setup/{code}`, no auth, CSRF-exempt, throttle `relay-setup` at 10 per minute per IP. Success `200 {"token": "..."}` with `Cache-Control: no-store`. Every failure `404 {"error": "Setup link is invalid, expired, or already used."}`. `GET` gives `405`.
- Install command, exactly: `curl -fsSL <install_url> | sudo sh -s -- --setup <APP_URL>/relay-setup/<code>`, where `<install_url>` is `config('services.receipt_relay.install_url')`, default `https://raw.githubusercontent.com/ryantology/receipt-relay/main/install.sh`.
- Never log the code or the token. Never send `shim_token` to the browser.
- Keep rules in PHP, not SQL (see `CLAUDE.md`, "Rules Live in PHP, Not SQL"). Expiry and use checks are PHP comparisons on loaded models; plain Eloquent equality and `lockForUpdate()` are fine.
- Follow `CLAUDE.md`: Pint after PHP changes, testing philosophy, no new dependencies, Google documentation style and no em dashes in copy, public repo has no personal details (use `example.com`).
- Branch `feature/relay-setup-link` (this worktree). Never commit to `main`. Push and open a PR at the end with a short, non-technical description.

## Review Focus

1. Two requests redeem the same code at the same moment: only one gets the token. SQLite ignores row locks, so tests cannot prove this; the reviewer checks that `redeem()` reads the link with `lockForUpdate()` inside `DB::transaction()` and marks it used before returning. Pinned by code review in Task 1.
2. A code that is valid except that its printer was deleted returns the generic `404`, never a server error. Pinned in Task 2 (`test_link_for_deleted_printer_is_not_found`).
3. A member who is not an admin posts `token_source=generate` directly: refused, no printer created. Pinned in Task 3 (`test_members_cannot_generate_tokens`).
4. An admin edits an app-generated printer without changing its endpoint: the token stays the same and no new command appears. Pinned in Task 3 (`test_editing_generated_printer_without_endpoint_change_keeps_token`).
5. The setup URL uses `APP_URL` even when the request arrives on another host. Pinned in Task 1 (`test_command_uses_app_url`).

---

### Task 1: Setup links model and service

**Files:**
- Create: migration `create_relay_setup_links_table`, migration `add_relay_setup_fields_to_printers_table`, `app/Models/RelaySetupLink.php`, `database/factories/RelaySetupLinkFactory.php`, `app/Services/RelaySetupService.php`, `tests/Feature/RelaySetupServiceTest.php`
- Modify: `app/Models/Printer.php`, `config/services.php`

**Interfaces:**
- Produces:
  - Table `relay_setup_links`: `id`, `printer_id` (foreign key, cascade on delete), `code_hash` (string 64, unique), `expires_at` (timestamp), `used_at` (nullable timestamp), timestamps.
  - `printers` columns: `shim_token_generated` (boolean, default false), `relay_set_up_at` (nullable timestamp). Cast both on `Printer`; add to `$fillable`; add `Printer::setupLinks(): HasMany`.
  - `RelaySetupLink` model: casts `expires_at`, `used_at` to datetime; `printer(): BelongsTo`; `isUsable(): bool` (unused and `expires_at` in the future, compared in PHP).
  - `config('services.receipt_relay.install_url')` from env `RECEIPT_RELAY_INSTALL_URL` with the default in Global Constraints.
  - `RelaySetupService`:
    - `generateToken(): string` (48 chars)
    - `issue(Printer $printer): array{command: string, expires_at: \Carbon\CarbonInterface}` voids the printer's unused links (sets `used_at` to now) and creates a new one, all in one transaction with the printer row locked.
    - `redeem(string $code): ?string` returns the printer's token or `null`. In one transaction: find the link by `code_hash` with `lockForUpdate()`; return `null` if missing, not usable, or its printer is gone; otherwise set `used_at` and the printer's `relay_set_up_at` to now and return the token.

- [ ] **Step 1: Write failing tests** in `tests/Feature/RelaySetupServiceTest.php`:
  - `test_issue_returns_command_and_stores_only_a_hash`: the command matches the Global Constraints format; the stored `code_hash` equals `hash('sha256', <code parsed from the command>)`; no column holds the plain code.
  - `test_command_uses_app_url`: with `config(['app.url' => 'https://mise-en-place.example.com'])`, the command contains `https://mise-en-place.example.com/relay-setup/`.
  - `test_redeem_returns_token_once`: first `redeem` returns the printer's token and sets `relay_set_up_at`; second returns `null`.
  - `test_expired_link_is_not_redeemable`: travel 15 minutes and 1 second; `null`.
  - `test_new_link_voids_earlier_unused_links`: issue twice; the first code returns `null`, the second returns the token.
  - `test_unknown_code_returns_null`.
  - `test_generated_token_is_48_url_safe_characters`.

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/RelaySetupServiceTest.php`; confirm failures.

- [ ] **Step 3: Implement** the migrations (`php artisan make:migration`), model, factory, config, and service.

- [ ] **Step 4: Run** the tests; expect PASS. Run `vendor/bin/pint --dirty --format agent`.

- [ ] **Step 5: Commit** `Add relay setup links`.

### Task 2: Public setup endpoint

**Files:**
- Create: `app/Http/Controllers/RelaySetupController.php`, `tests/Feature/RelaySetupEndpointTest.php`
- Modify: `routes/web.php`, `bootstrap/app.php` (CSRF `except: ['relay-setup/*']`), `app/Providers/AppServiceProvider.php` (limiter `relay-setup`)

**Interfaces:**
- Consumes: `RelaySetupService::redeem()`.
- Produces: route `relay-setup.redeem`, `POST relay-setup/{code}`, invokable controller, outside the `auth` groups.

- [ ] **Step 1: Write failing tests:**
  - `test_valid_code_returns_token_without_caching`: `200`, JSON `{"token": <token>}`, `Cache-Control` contains `no-store`; works with no session and no CSRF token.
  - `test_used_expired_and_unknown_codes_are_not_found`: each `404` with exactly `{"error": "Setup link is invalid, expired, or already used."}`.
  - `test_link_for_deleted_printer_is_not_found`: delete the printer after issuing (cascade removes the link); `404`.
  - `test_get_is_not_allowed`: `GET /relay-setup/<valid code>` gives `405`, and the code still redeems afterwards with `POST`.
  - `test_setup_endpoint_is_rate_limited`: the 11th request in a minute from one IP gives `429`.

- [ ] **Step 2: Run** the tests; confirm failures.

- [ ] **Step 3: Implement** the controller, route, CSRF exemption, and limiter (`Limit::perMinute(10)->by('relay-setup|'.$request->ip())`).

- [ ] **Step 4: Run** the tests; expect PASS. Pint.

- [ ] **Step 5: Commit** `Add relay setup endpoint`.

### Task 3: Printer flows

**Files:**
- Modify: `app/Http/Controllers/PrinterController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php`
- Test: `tests/Feature/PrinterControllerTest.php`

**Interfaces:**
- Consumes: `RelaySetupService::generateToken()`, `::issue()`.
- Produces:
  - `store` accepts `token_source` in `generate` or `manual` (default `manual`, so existing clients and tests keep working). `generate` requires admin (validation error on `token_source` otherwise); `shim_token` is then not accepted and the printer gets a generated token with `shim_token_generated = true`. `manual` keeps today's rules and sets `shim_token_generated = false`.
  - New route `printers.setupLink`: `POST printers/{printer}/setup-link`, under `can:admin`. Issues a link for the current token (no rotation).
  - `update`: when `shim_token_generated` is true and the endpoint changes and no `shim_token` was entered, skip the "enter the token again" rule, set a new generated token, and issue a link. Access secret rules are unchanged. Entering a `shim_token` by hand sets `shim_token_generated = false`.
  - Every path that issues a link flashes `relay_setup` = `{printer_id, command, expires_at}` (ISO string). Share it in `HandleInertiaRequests` under `flash.relay_setup`. Remove the unused `created_printer` flash key.
  - `index` adds per printer: `shim_token_generated`, `relay_set_up_at` (ISO or null), `relay_setup_pending` (true when an unused, unexpired link exists, computed in PHP from eager-loaded links).

- [ ] **Step 1: Write failing tests** in `PrinterControllerTest`:
  - `test_admin_can_add_printer_with_generated_token`: `token_source=generate`; printer has a 48-character token and `shim_token_generated`; session flash `relay_setup.command` contains `/relay-setup/`; the token string appears nowhere in the response or flash.
  - `test_members_cannot_generate_tokens`: non-admin with `token_source=generate`; validation error on `token_source`; no printer created.
  - `test_manual_token_still_works`: existing behavior with `token_source=manual`.
  - `test_admin_can_create_new_install_command_without_changing_token`: token unchanged; new command flashed; earlier link no longer redeems.
  - `test_members_cannot_create_install_commands`: `403`.
  - `test_changing_endpoint_of_generated_printer_rotates_token`: no `shim_token` entered; token changes; command flashed.
  - `test_editing_generated_printer_without_endpoint_change_keeps_token`: rename only; token unchanged; no `relay_setup` flash.
  - `test_index_reports_relay_setup_state`: pending after issue, `relay_set_up_at` set after redeem.

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/PrinterControllerTest.php`; confirm the new tests fail.

- [ ] **Step 3: Implement.**

- [ ] **Step 4: Run** the full suite `php artisan test --compact`; expect PASS. Pint.

- [ ] **Step 5: Commit** `Add generated relay tokens and install commands to printers`.

### Task 4: Printers page and docs

**Files:**
- Modify: `resources/js/Pages/Printers/Index.vue`, `docs/deployment.md`, `README.md`, `CLAUDE.md`, `.env.example`

**Interfaces:**
- Consumes: `flash.relay_setup`, printer fields from Task 3, routes `printers.store` (`token_source`), `printers.setupLink`.

- [ ] **Step 1: Update the Add printer form.** For admins, a choice between "Set up a new relay" (default; no token field) and "I already have a relay token" (current token field). Members see only the token field. Send `token_source`.

- [ ] **Step 2: Add the install command panel.** When `flash.relay_setup` is present, show it on the matching printer: the command in a read-only code block with a **Copy** button (`navigator.clipboard.writeText`, with a "Copied" state), "Works once. Expires at <local time>.", and "Run this on the machine connected to the printer." The command is only in this flash; it disappears on reload.

- [ ] **Step 3: Add per-printer state and action.** Show "Waiting for relay setup" when `relay_setup_pending`, or "Relay set up <relative time>" when `relay_set_up_at` is set. Admins get a **New install command** button posting to `printers.setupLink`. In the edit form, for `shim_token_generated` printers, the token field's help text says that changing the endpoint creates a new token and install command.

- [ ] **Step 4: Update docs.** `docs/deployment.md` step 4: lead with the setup-link path (create the printer in the app, run the shown command on the Pi), keep the manual install as the alternative, and rename "print shim" to receipt-relay where it refers to the program. `README.md` "Printers" section to match. `CLAUDE.md`: `RelaySetupService`, `RelaySetupLink`, the new endpoint, and the printer fields. `.env.example`: commented `RECEIPT_RELAY_INSTALL_URL`.

- [ ] **Step 5: Run** `npm run build` and `php artisan test --compact`; expect success. Check the page in the browser as an admin and as a member: add a printer each way, copy the command, create a new command.

- [ ] **Step 6: Commit** `Show relay install commands on the Printers page`, push, and open the PR.
