# Cloud Hosting (App Side) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Mise En Place safe and ready to run on Laravel Cloud: passkey-only login with admin-sent invites, printing through a remote print shim instead of a direct TCP connection, a bundled CJK font, Postgres readiness, and a one-time recipe import.

**Architecture:** `laravel/passkeys` provides the WebAuthn routes and actions; the app adds an `auth` gate over every page, an invite table and flow that signs a person in only to register a passkey, and an admin Users page. Receipts are rendered to bytes in memory and posted by a new `PrintShimClient` to `POST {endpoint_url}/print` with a bearer token and Cloudflare Access service token headers.

**Tech Stack:** Laravel 13, Inertia v3 + Vue 3, shadcn-vue, `laravel/passkeys` (server, v0.3.x) + `@laravel/passkeys` (npm, v0.4.x), `mike42/escpos-php`, Laravel HTTP client, Postgres in production (SQLite locally and in tests).

**Spec:** `docs/superpowers/specs/2026-11-30-cloud-hosting-print-shim-design.md`

**Out of scope for this plan:** the Go print shim (its own repository and its own plan, written next), and the actual Laravel Cloud and Cloudflare setup (a runbook in `docs/deployment.md` from Task 10, carried out by the owner).

## Global Constraints

- App hostname `mise-en-place.example.com`; shim hostname `receipt-printer.example.com` (placeholders).
- This is a public repository. No real names, email addresses, domains, IPs, or tokens in code, tests, docs, fixtures, or commit messages. Real values live only in environment variables and Cloudflare configuration. Use `example.com` and generic names in examples and tests.
- Passkeys are the only way to sign in. No password, magic-link, or social login routes or fields; no sign-up.
- Every route requires authentication except: the login page, the passkey login endpoints, the invite link, and `/up`.
- Invite links are single-use and expire after 24 hours. Issuing a new invite invalidates earlier unused invites for that user.
- Nothing may keep the app awake: no queued jobs, no scheduler, no polling. Mail is sent synchronously.
- Shim requests time out after about 15 seconds. Secrets (`shim_token`, `cf_access_client_secret`) are encrypted at rest and never sent to the browser.
- Printing stays synchronous; `PrintJob` keeps only `completed` / `failed`.
- Project rules: never commit to `main` (check `git branch --show-current` first), no em dashes, no `Co-Authored-By` or tool attribution, run `vendor/bin/pint --dirty --format agent` after PHP changes, follow the Testing Philosophy in `CLAUDE.md`, never run `migrate:fresh` against a real database without asking.

## Review Focus

1. **An invite link opened while someone else is signed in on that browser** - the current session must be replaced by the invitee, never attach a passkey to the wrong account. Test in Task 3.
2. **A cancelled or failed passkey prompt during invite setup** - the person stays on the setup page and can retry with the same link until it expires; they cannot reach the rest of the app meanwhile. Test in Task 3.
3. **Cloudflare Access rejecting the service token** - Access answers with a 403 or a redirect to its login page, not the shim's JSON. That must read as "Print shim rejected the credentials", not a generic failure or a followed redirect. Test in Task 7.
4. **Editing a printer without re-entering secrets** - leaving the token and secret fields blank must keep the stored values, not wipe them. Test in Task 6.
5. **Admin removing themselves, or the last admin** - must be refused so the household cannot lock itself out of the Users page. Test in Task 4.

---

### Task 1: Prove the schema runs on Postgres

**Files:**
- Possibly modify: any migration in `database/migrations/` that fails on Postgres

**Interfaces:**
- Produces: confidence that `php artisan migrate` and the suite pass on Postgres before new migrations are added.

- [ ] **Step 1: Start a throwaway Postgres**

Run: `docker run -d --rm --name mep-pg -e POSTGRES_PASSWORD=secret -e POSTGRES_DB=mise_en_place -p 54329:5432 postgres:17`
Expected: a container id.

- [ ] **Step 2: Run migrations and the suite against it**

Run: `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=54329 DB_DATABASE=mise_en_place DB_USERNAME=postgres DB_PASSWORD=secret php artisan migrate --force` then the same env with `php artisan test --compact`.
Expected: migrations complete; all tests pass. `phpunit.xml` may force SQLite; if so pass the env with `--env` overrides or temporarily edit a local copy, never commit that change.

- [ ] **Step 3: Fix any migration that fails on Postgres** (likely candidates: the column renames in `2026_03_01_060000_refactor_print_agents_to_printers.php`). Only change what Postgres rejects; SQLite behavior must stay the same.

- [ ] **Step 4: Stop the container** - `docker stop mep-pg`. Keep the command for Task 10.

- [ ] **Step 5: Commit** (only if a migration changed) - `git commit -m "Make migrations run on Postgres"`

---

### Task 2: Passkey login and the auth gate

**Files:**
- Modify: `composer.json`, `package.json` (add `laravel/passkeys`, `@laravel/passkeys`)
- Create: `config/passkeys.php` (published), passkeys migration (published)
- Create: `database/migrations/xxxx_make_users_passkey_only.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`
- Create: `app/Http/Controllers/Auth/SessionController.php`
- Create: `resources/js/Pages/Auth/Login.vue`
- Modify: `routes/web.php`, `bootstrap/app.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Layouts/AppLayout.vue`
- Modify: every existing feature test class (sign in a user in `setUp`)
- Test: `tests/Feature/Auth/AuthGateTest.php`

**Interfaces:**
- Produces: `User implements Laravel\Passkeys\Contracts\PasskeyUser` using `PasskeyAuthenticatable`; `users.is_admin` boolean (default false); `users.password` nullable; `UserFactory::admin()` state; named routes `login` (GET), `logout` (POST); shared Inertia prop `auth.user` = `{id, name, email, is_admin}` or null.

- [ ] **Step 1: Install packages** - `composer require laravel/passkeys:^0.3` and `npm install @laravel/passkeys@^0.4`; `php artisan vendor:publish --tag=passkeys-migrations --tag=passkeys-config`.

- [ ] **Step 2: Configure `config/passkeys.php`:** `management_middleware` => `[]` (the default `password.confirm` cannot work without passwords), keep `throttle` => `'throttle:6,1'`, `redirect` => `'/'`. Relying party ID stays derived from `APP_URL`.

- [ ] **Step 3: Write the failing tests** in `AuthGateTest`:

```php
#[DataProvider('protectedRoutes')]
public function test_guests_are_redirected_to_login(string $method, string $uri): void
{
    $this->call($method, $uri)->assertRedirect('/login');
}
// protectedRoutes: GET /, GET /recipes, GET /recipes/create, POST /recipes,
// GET /printers, POST /printers, GET /account, GET /users

public function test_login_page_is_public(): void  // GET /login -> 200, component Auth/Login
public function test_signed_in_user_visiting_login_is_redirected_home(): void
public function test_logout_ends_the_session(): void  // POST /logout -> redirect /login, assertGuest()
public function test_health_check_stays_public(): void // GET /up -> 200
public function test_there_is_no_password_or_registration_route(): void
// assert route('register'), route('password.request') are not defined: Route::has(...) === false
```

- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/Auth/AuthGateTest.php` - expect failures.

- [ ] **Step 5: Implement.**
  - Migration: `password` nullable, add `is_admin` boolean default false.
  - `User`: implement `PasskeyUser`, use `PasskeyAuthenticatable`, add `is_admin` cast, remove `password` from `$fillable`.
  - `UserFactory`: `password` => null, `admin()` state.
  - `SessionController@create` renders `Auth/Login`; `@destroy` logs out, invalidates session, regenerates token, redirects to `login`.
  - `routes/web.php`: `GET /login` (guest), `POST /logout` (auth); wrap all existing routes in `Route::middleware('auth')->group(...)`.
  - `Login.vue`: uses `usePasskeyVerify({ autofill: true, onSuccess: r => router.visit(r.redirect) })` from `@laravel/passkeys/vue`, an email input with `autocomplete="email webauthn"`, one "Sign in with passkey" button, error text. No layout nav.
  - Share `auth.user` in `HandleInertiaRequests`. `AppLayout`: show nav only when signed in, add Account link, Users link when `is_admin`, and a Sign out button (`router.post('/logout')`).

- [ ] **Step 6: Update existing feature tests** to `$this->actingAs(User::factory()->create())` in `setUp`. Do not delete any test.

- [ ] **Step 7: Run the full suite** - `php artisan test --compact`. Expected: all pass.

- [ ] **Step 8: Pint and commit** - `git commit -m "Require passkey login for every page"`

---

### Task 3: Invites and first passkey setup

**Files:**
- Create: `app/Models/Invite.php`, `database/migrations/xxxx_create_invites_table.php`, `database/factories/InviteFactory.php`
- Create: `app/Services/InviteService.php`, `app/Mail/InviteMail.php` + `resources/views/mail/invite.blade.php` (markdown mail)
- Create: `app/Http/Controllers/Auth/InviteController.php`, `app/Http/Middleware/EnsurePasskeySetUp.php`, `app/Listeners/ConsumePasskeyInvite.php`
- Create: `app/Console/Commands/InviteUser.php`
- Create: `resources/js/Pages/Auth/SetupPasskey.vue`
- Modify: `routes/web.php`, `bootstrap/app.php` (middleware alias)
- Test: `tests/Feature/Auth/InviteTest.php`, `tests/Feature/Auth/InviteUserCommandTest.php`

**Interfaces:**
- Consumes: `User` with `passkeys()` and `is_admin` (Task 2).
- Produces:
  - `invites` table: `id`, `user_id` (cascade delete), `token_hash` (sha256 hex, unique), `expires_at`, `used_at` nullable, `revoked_at` nullable, timestamps.
  - `InviteService::issue(User $user, bool $revokeExistingPasskeys = false): string` - revokes earlier unused invites, optionally deletes the user's passkeys, creates an invite valid 24 hours, sends `InviteMail` synchronously, returns the plain URL `route('invites.accept', $token)`.
  - `InviteService::inviteNewUser(string $email, string $name, bool $isAdmin = false): array{user: User, url: string}` - creates the user (or finds by email) and calls `issue`.
  - Routes: `GET /invites/{token}` named `invites.accept` (public); `GET /setup-passkey` named `passkey.setup` (auth).
  - Session key `passkey_invite_id`.
  - Middleware alias `passkey.setup` (`EnsurePasskeySetUp`) applied to the main auth group.

- [ ] **Step 1: Write the failing tests** in `InviteTest`:

```php
test_valid_invite_signs_in_and_sends_to_passkey_setup()      // GET link -> redirect /setup-passkey, assertAuthenticatedAs($user), session has passkey_invite_id
test_expired_invite_is_rejected()                            // travel 24h+1m -> redirect /login with flash error containing 'expired', assertGuest()
test_used_invite_is_rejected()
test_reissued_invite_invalidates_the_older_link()            // issue twice, first URL rejected, second accepted
test_invite_replaces_another_signed_in_user()                // actingAs($other) then open link -> assertAuthenticatedAs($invitee)
test_invitee_cannot_reach_app_before_registering_a_passkey() // after accept, GET /recipes -> redirect /setup-passkey
test_user_without_passkeys_is_sent_to_setup()                // actingAs user with 0 passkeys, GET / -> redirect /setup-passkey
test_registering_a_passkey_consumes_the_invite()             // dispatch PasskeyRegistered($user, $passkey) with session invite id -> invite used_at set, session key gone, GET / -> 200
test_cancelled_registration_keeps_the_link_usable()          // accept, do not register, log out, accept same link again -> redirect /setup-passkey
test_issue_with_revoke_deletes_existing_passkeys()
test_invite_email_is_sent_with_the_link()                    // Mail::fake(); assertSent(InviteMail::class, fn ($m) => $m->hasTo($email) && str_contains($m->url, '/invites/'))
```

Passkey rows in tests: `$user->passkeys()->create(['name' => 'Laptop', 'credential_id' => Str::random(32), 'credential' => ['fake' => true]])`.

In `InviteUserCommandTest`:

```php
test_command_creates_admin_and_prints_link() // artisan user:invite admin@example.com "Admin" --admin -> exit 0, output contains '/invites/', user is_admin
test_command_reissues_for_existing_user_and_keeps_passkeys()
test_command_revoke_existing_deletes_passkeys()
```

- [ ] **Step 2: Run them** - expect failures.

- [ ] **Step 3: Implement.**
  - Tokens: `Str::random(64)`, store `hash('sha256', $token)`. Look up by hash; valid means `used_at`, `revoked_at` null and `expires_at` in the future.
  - `InviteController@accept`: invalid -> redirect `login` with `error` "This invite link is invalid or has expired. Ask for a new one."; valid -> if signed in, log out and regenerate session; `Auth::login($invite->user)`; put `passkey_invite_id`; redirect `passkey.setup`.
  - `EnsurePasskeySetUp`: if session has `passkey_invite_id` or `! $user->hasPasskeysEnabled()`, redirect to `passkey.setup`. The setup page, `logout`, and the package's `/user/passkeys*` routes sit outside the middleware.
  - `ConsumePasskeyInvite` listens for `Laravel\Passkeys\Events\PasskeyRegistered`; when the session holds an invite id belonging to `$event->user`, set `used_at` and forget the key.
  - `SetupPasskey.vue`: greets by name, a passkey name input defaulting to "This device", `usePasskeyRegister()`; on success `router.visit('/')`; shows the error and a retry button on failure.
  - `user:invite {email} {name} {--admin} {--revoke-existing}`: uses `InviteService`, prints the URL. `--admin` sets `is_admin` on new or existing users.

- [ ] **Step 4: Run the tests** - expect pass. Run the full suite.

- [ ] **Step 5: Pint and commit** - `git commit -m "Add admin invites and first passkey setup"`

---

### Task 4: Admin Users page

**Files:**
- Create: `app/Http/Controllers/UserController.php`, `resources/js/Pages/Users/Index.vue`
- Modify: `app/Providers/AppServiceProvider.php` (gate), `routes/web.php`
- Test: `tests/Feature/UserControllerTest.php`

**Interfaces:**
- Consumes: `InviteService` (Task 3).
- Produces: gate `admin` (`fn (User $user) => $user->is_admin`); routes under `can:admin`: `GET /users` `users.index`, `POST /users` `users.store` (`email`, `name`), `POST /users/{user}/invite` `users.invite` (`revoke_existing` bool), `DELETE /users/{user}` `users.destroy`.

- [ ] **Step 1: Write the failing tests:**

```php
test_non_admin_gets_403_on_every_users_route()
test_admin_sees_users_with_passkey_counts()        // props users.*: id, name, email, is_admin, passkey_count, has_pending_invite
test_admin_can_invite_a_new_person()               // Mail::fake(); POST /users -> user exists, InviteMail sent
test_inviting_an_existing_email_is_a_validation_error()
test_admin_can_resend_invite_and_revoke_passkeys() // revoke_existing=true -> passkeys deleted, older invite revoked
test_admin_cannot_remove_themselves()              // DELETE own id -> error flash, user still exists
test_admin_can_remove_another_user()               // user, passkeys, invites gone
```

- [ ] **Step 2: Run** - expect failures. **Step 3: Implement** the controller and page (shadcn-vue `Card`, `Dialog`, `Input`, `Button`; a "revoke existing passkeys" checkbox in the resend dialog). There is no way to grant admin in the UI. **Step 4: Run** - pass. **Step 5: Pint and commit** - `git commit -m "Add admin page for inviting household members"`

---

### Task 5: Account page and passkey management

**Files:**
- Create: `app/Http/Controllers/AccountController.php`, `resources/js/Pages/Account/Index.vue`
- Create: `app/Actions/DeletePasskeyUnlessLast.php` (extends `Laravel\Passkeys\Actions\DeletePasskey`)
- Modify: `app/Providers/AppServiceProvider.php` (bind the action), `routes/web.php`
- Test: `tests/Feature/AccountTest.php`

**Interfaces:**
- Produces: `GET /account` `account.index` with prop `passkeys`: `[{id, name, created_at, last_used_at}]` (never the credential). Add and remove use the package routes `/user/passkeys/options`, `POST /user/passkeys`, `DELETE /user/passkeys/{passkey}`.

- [ ] **Step 1: Write the failing tests:**

```php
test_account_page_lists_only_my_passkeys()
test_removing_my_last_passkey_is_refused()   // DELETE /user/passkeys/{id} -> session error 'passkey', row still exists
test_removing_one_of_two_passkeys_works()
test_cannot_remove_someone_elses_passkey()   // 403
```

- [ ] **Step 2: Run** - fail. **Step 3: Implement:** `DeletePasskeyUnlessLast::__invoke(Authenticatable $user, Passkey $passkey): void` throws `ValidationException::withMessages(['passkey' => "You can't remove your only passkey. Add another one first."])` when the user has one passkey, else calls the parent; bind it in `AppServiceProvider`. The page uses `usePasskeyRegister` to add and `router.delete` to remove. **Step 4: Run** - pass. **Step 5: Pint and commit** - `git commit -m "Add account page for managing passkeys"`

---

### Task 6: Printer settings point at a print shim

**Files:**
- Create: `database/migrations/xxxx_point_printers_at_print_shim.php`
- Modify: `app/Models/Printer.php`, `app/Http/Controllers/PrinterController.php` (index, store, update), `resources/js/Pages/Printers/Index.vue`
- Modify: `tests/Feature/PrinterControllerTest.php`, `tests/Feature/RecipeControllerTest.php`, `tests/Feature/HomePageTest.php` (printer fixtures)

**Interfaces:**
- Produces: `printers` columns `endpoint_url` (nullable at DB level so existing local rows survive), `shim_token` (text, `encrypted` cast), `cf_access_client_id` (nullable), `cf_access_client_secret` (text nullable, `encrypted` cast); `ip_address` and `port` dropped. Index payload per printer: `id, name, endpoint_url, cf_access_client_id, has_shim_token, has_cf_access_client_secret, paper_width, condensed, is_default, recent_jobs`.

- [ ] **Step 1: Rewrite the IP/port tests** in `PrinterControllerTest` for the new fields (do not drop coverage; convert each), and add:

```php
test_create_printer_requires_https_endpoint()          // 'http://x' and 'not-a-url' -> errors on endpoint_url
test_create_printer_requires_shim_token()
test_printers_page_never_sends_secrets()               // json of props lacks the token and secret values; has_shim_token === true
test_update_with_blank_secrets_keeps_stored_values()   // Review Focus 4
test_clearing_access_client_id_clears_the_secret()
test_secrets_are_encrypted_at_rest()                   // raw DB value !== plain token
```

- [ ] **Step 2: Run** - fail. **Step 3: Implement** the migration, casts, validation (`endpoint_url` `required|url:https|max:255`, `shim_token` `required` on store and `nullable` on update, `cf_access_client_id` `nullable|string|max:255`, `cf_access_client_secret` `nullable|string` and `required_with:cf_access_client_id` on store), and the form fields (secrets as `type="password"`, placeholder "Leave blank to keep" on edit). Strip a trailing slash from `endpoint_url` on save. **Step 4: Run** the three test files - pass (print tests still mock the formatter until Task 7). **Step 5: Pint and commit** - `git commit -m "Store print shim settings on printers"`

---

### Task 7: Print through the shim

**Files:**
- Create: `app/Services/PrintShimClient.php`, `app/Exceptions/PrintShimException.php`
- Modify: `app/Services/ReceiptFormatterService.php` (replace `printToNetwork` with `render`), `app/Http/Controllers/RecipeController.php` (`print`), `app/Http/Controllers/PrinterController.php` (`testPrint`)
- Modify: `tests/Unit/ReceiptFormatterServiceTest.php`, `tests/Feature/RecipeControllerTest.php`, `tests/Feature/PrinterControllerTest.php`
- Test: `tests/Feature/PrintShimClientTest.php`

**Interfaces:**
- Consumes: Printer fields (Task 6).
- Produces:
  - `ReceiptFormatterService::render(Recipe $recipe, int $lineWidth = 42): string` - all three sections into a `DummyPrintConnector`, returns `getData()`.
  - `PrintShimClient::print(Printer $printer, string $receipt): void` - throws `PrintShimException` (message is user-facing).
  - `PrintShimClient::status(Printer $printer): array{online: bool, printer_reachable: bool, message: ?string}` - never throws.

- [ ] **Step 1: Write the failing tests** in `PrintShimClientTest` with `Http::fake`:

```php
test_print_posts_bytes_with_bearer_and_access_headers()
// assertSent: POST https://receipt-printer.example/print, body === bytes, Content-Type application/octet-stream,
// Authorization 'Bearer tok', CF-Access-Client-Id, CF-Access-Client-Secret
test_access_headers_are_omitted_when_not_configured()

#[DataProvider('failures')] test_print_failures_become_clear_messages(response, expectedMessage)
// 401 -> 'Print shim rejected the credentials'
// 403 (Cloudflare Access) -> 'Print shim rejected the credentials'
// 302 to cloudflareaccess.com -> 'Print shim rejected the credentials' (redirects are not followed)
// 502 -> 'Printer is offline'
// 504 -> 'Printer did not respond'
// 413 -> 'Receipt is too large for the print shim'
// 500 -> 'Print failed (HTTP 500)'
// ConnectionException -> 'Could not reach the print shim. Is the Pi online?'

test_status_reports_online_and_reachable()
test_status_reports_offline_on_connection_failure()   // online false, message set
```

Add to `RecipeControllerTest`: `test_print_sends_rendered_receipt_to_shim` (Http::fake 200, job `completed`) and `test_print_failure_shows_shim_message` (Http::fake 502, flash error contains 'Printer is offline', job `failed` with that `error_message`). Replace the `printToNetwork` mocks. Convert the formatter unit tests to call `render()`.

- [ ] **Step 2: Run** - fail. **Step 3: Implement.** Use `Http::withToken()->withHeaders()->withoutRedirecting()->connectTimeout(5)->timeout(15)->withBody($receipt, 'application/octet-stream')->post($printer->endpoint_url.'/print')`. Treat any 3xx, 401, or 403 as rejected credentials. Remove `printToNetwork` and the `NetworkPrintConnector` import. Both controllers render, then call `print`, and record the `PrintShimException` message on the job. **Step 4: Run** the full suite - pass. **Step 5: Pint and commit** - `git commit -m "Send receipts to the home print shim"`

---

### Task 8: Printer status on the Printers page

**Files:**
- Modify: `app/Http/Controllers/PrinterController.php` (add `status`), `routes/web.php`, `resources/js/Pages/Printers/Index.vue`
- Test: `tests/Feature/PrinterControllerTest.php`

**Interfaces:**
- Consumes: `PrintShimClient::status` (Task 7).
- Produces: `GET /printers/{printer}/status` `printers.status` -> JSON `{online, printer_reachable, message}`.

- [ ] **Step 1: Write failing tests:** `test_status_endpoint_returns_shim_status` (Http::fake `/status` 200 `{ok:true, printer_reachable:true, version:'0.1.0'}`) and `test_status_endpoint_reports_offline` (connection failure -> `online: false`). **Step 2: Run** - fail. **Step 3: Implement**; the page requests each printer's status after mount (Inertia v3 `useHttp`) and shows a badge: Checking / Online / Printer unreachable / Offline. No polling. **Step 4: Run** - pass. **Step 5: Pint and commit** - `git commit -m "Show print shim status on the Printers page"`

---

### Task 9: Bundled CJK font

**Files:**
- Create: `resources/fonts/NotoSansCJKsc-Regular.otf`, `resources/fonts/OFL.txt` (from `notofonts/noto-cjk`, `Sans/OTF/SimplifiedChinese/`; covers Simplified and Traditional Chinese characters and Japanese kana)
- Modify: `app/Services/ReceiptFormatterService.php` (drop `CJK_FONT_CANDIDATES`; font path from `config('services.receipt.cjk_font')`), `config/services.php`
- Test: `tests/Unit/ReceiptFormatterServiceTest.php`

**Interfaces:**
- Produces: `config('services.receipt.cjk_font')`, default `resource_path('fonts/NotoSansCJKsc-Regular.otf')`.

- [ ] **Step 1: Write the failing test:**

```php
public function test_cjk_title_prints_as_an_image_with_the_bundled_font(): void
{
    $recipe = $this->makeRecipe(['title' => 'Taiwanese Braised Minced Pork Over Rice (肉燥饭)']);
    $output = $this->formatter->render($recipe);
    $this->assertStringContainsString("\x1dv0", $output);      // GS v 0 raster image
    $this->assertStringNotContainsString('肉燥饭', $output);    // never sent as raw text
}
```

Also `test_japanese_kana_prints_as_an_image` with a cooking step containing `みりん`.

- [ ] **Step 2: Run** - expect fail (or pass only on machines with a system font; set the config to the bundled path so the result does not depend on the machine). **Step 3: Add the font and config; remove the candidate search.** Fail loudly (exception) if the configured file is missing rather than silently printing garbage. **Step 4: Run** - pass. **Step 5: Commit** - `git commit -m "Bundle a CJK font for receipts"`

---

### Task 10: Recipe import, environment, and docs

**Files:**
- Create: `app/Console/Commands/ImportRecipesFromSqlite.php`
- Test: `tests/Feature/ImportRecipesFromSqliteTest.php`
- Modify: `.env.example`, `docs/deployment.md`, `README.md`, `CLAUDE.md`

**Interfaces:**
- Produces: `php artisan recipes:import-sqlite {path} {--dry-run}`.

- [ ] **Step 1: Write failing tests** (build a temp SQLite file with a `recipes` table on a runtime connection):

```php
test_imports_recipes_with_all_parsed_fields()
test_dry_run_reports_counts_and_writes_nothing()
test_running_twice_does_not_duplicate()            // skips recipes whose source_url already exists
test_skips_leftover_test_print_recipes()           // source_url 'mise-en-place://test-print'
test_missing_file_fails_with_clear_message()
```

- [ ] **Step 2: Run** - fail. **Step 3: Implement**: copies `title, source_url, servings, prep_time, cook_time, original_html, raw_text, parsed_data, shopping_list, mise_en_place, cooking_steps, created_at, updated_at`; prints imported and skipped counts. Print jobs and printers are not copied. **Step 4: Run** - pass.

- [ ] **Step 5: Environment and docs.**
  - `.env.example`: production notes for `APP_URL=https://mise-en-place.example.com`, `DB_CONNECTION=pgsql`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER` + provider credentials, `MAIL_FROM_ADDRESS`, optional `PASSKEYS_USER_HANDLE_SECRET`.
  - `docs/deployment.md`: replace the Pi app deployment with a runbook: Laravel Cloud app and custom domain; new database in the existing Postgres cluster; env vars; build (`composer install`, `npm ci && npm run build`) and deploy (`php artisan migrate --force`); no workers or scheduler so the app hibernates; create the first admin with `php artisan user:invite ... --admin`; run `recipes:import-sqlite` against production once (dry run first); Cloudflare tunnel for `receipt-printer.example.com`, Access application with a Service Auth policy and service token; add the printer in the app.
  - `CLAUDE.md`: architecture (cloud app + shim), print data flow (`render` -> `PrintShimClient` -> shim -> printer), Printer fields, auth, new commands, env vars, Print System Notes.
  - `README.md`: matching summary.

- [ ] **Step 6: Re-run the Postgres check from Task 1** with the new migrations, plus the full suite on SQLite. Both pass.

- [ ] **Step 7: Pint and commit** - `git commit -m "Add recipe import and cloud deployment docs"`
