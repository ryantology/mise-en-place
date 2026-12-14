# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Maintaining This File

This file must stay accurate as the project evolves. Update CLAUDE.md when:

- **New services, models, or controllers** are added — update the Architecture section
- **New commands** are introduced (e.g., artisan commands, npm scripts) — update Common Commands
- **New environment variables** are required — update Environment Variables
- **New patterns or conventions** are established — add to Key Patterns
- **Dependencies change** (e.g., new major packages, printer library swap) — update relevant sections
- **Project structure changes** (e.g., new directories, renamed paths) — update Architecture and directory references
- **Git workflow changes** (e.g., branch naming, CI/CD) — update Git sections

When making structural changes to the project, check if CLAUDE.md needs a corresponding update before committing.

## Project Overview

Mise En Place is a recipe formatting tool that ingests recipes from URLs, uses Claude AI to reformat them into three structured sections (Shopping List, Mise En Place, Cooking Steps), stores them, and prints each section to a thermal receipt printer via auto-cut. The app runs on Laravel Cloud (Postgres) behind passkey-only login, and prints through receipt-relay (a small program at home) that is reached via a Cloudflare Tunnel.

**Stack:** Laravel 13 + Inertia.js + Vue 3 + Tailwind CSS 4 + shadcn-vue + Postgres in production (SQLite locally and in tests)

## Common Commands

```bash
# Development
php artisan serve           # Laravel dev server
npm run dev                 # Vite dev server (run alongside artisan serve)
npm run build               # Production build

# Database
php artisan migrate         # Run migrations
php artisan migrate:fresh   # Reset and re-run all migrations (local only; never rollback or fresh against live data)

# App-specific
php artisan user:invite {email} {name} [--admin] [--revoke-existing]   # Email a single-use passkey invite (also prints the link)
php artisan recipes:export {path} [--from=old.sqlite]                  # Write recipes to a JSON export (from the app DB or an old SQLite file)
php artisan recipes:import {path} [--dry-run]                          # Import a JSON export, skipping recipes already present

# Testing
php artisan test                              # Run all tests
php artisan test tests/Feature/SomeTest.php   # Run a single test file
php artisan test --filter="test name here"    # Run a single test by name

# Code formatting
./vendor/bin/pint           # PHP formatting (Laravel Pint / PSR-12)

# Artisan helpers
php artisan tinker          # Interactive REPL
php artisan route:list      # Show all registered routes

# Worktrees
bin/new-worktree feature/some-change      # Create a worktree + branch, install deps, migrate, build
bin/remove-worktree feature/some-change   # Remove the worktree and optionally delete the branch
```

## Architecture

### Cloud App + Home receipt-relay

The Laravel + Inertia/Vue app runs on Laravel Cloud. It scrapes and parses recipes (Claude API), stores them, renders receipts to ESC/POS bytes, and sends those bytes over HTTPS to receipt-relay running at home on the Raspberry Pi. The relay (separate repository, written in Go) listens on 127.0.0.1 behind a Cloudflare Tunnel with a Cloudflare Access service token, and writes the bytes to the printer. Nothing polls the app, and there are no queue workers or scheduler, so the app can hibernate. Mail and printing are synchronous.

### Authentication

- Passkeys only (`laravel/passkeys`, `@laravel/passkeys`). No passwords, magic links, social login, or sign-up.
- Every route requires `auth` and `passkey.setup` except the login page, passkey login endpoints, the invite link, and `/up`.
- Users are created by invite. `InviteService` issues single-use invite links (`Invite` model, 24 hour expiry, a new invite voids earlier unused ones) and `InviteMail` is sent synchronously. The link signs the person in for passkey setup only (`/setup-passkey`).
- `EnsurePasskeySetUp` sends users without a passkey to setup; `EnsurePasskeyRegistrationAllowed` limits who may register passkeys.
- `is_admin` users pass the `admin` gate and manage household members on `/users`. Admin can only be granted from the console (`user:invite --admin`).
- `/account` lets a user add and remove passkeys. The last passkey cannot be removed.

### Backend Structure
- **Services** (`app/Services/`): Business logic
  - `RecipeScraperService` — URL scraping, JSON-LD extraction, DOM parsing
  - `RecipeParserService` — Claude API integration for recipe formatting
  - `ReceiptFormatterService` - Recipe data to ESC/POS bytes (`render()`, using a `DummyPrintConnector`); CJK text uses the bundled font in `resources/fonts` (config `services.receipt.cjk_font`)
  - `PrintShimClient` - Posts rendered bytes to `{endpoint_url}/print` (Bearer token plus Cloudflare Access headers, 15 second timeout), reads `/status`, and maps failures to clear messages
  - `RelaySetupService` - Issues and redeems relay setup links (`RelaySetupLink`) and builds the install command from `services.receipt_relay.install_url` (env `RECEIPT_RELAY_INSTALL_URL`) and `APP_URL`. The command is shown once via the `relay_setup` flash and never rebuilt client-side
  - `InviteService` - Creates users and invites, voids older invites, sends `InviteMail`
  - `RecipeArchive` - JSON export/import of recipes (format `mise-en-place-recipes` v1, no `original_html`), deduplicated by source URL or title. Used by the commands and the admin Export/Import buttons on the Recipes page
- **Models** (`app/Models/`): Eloquent models with JSON cast fields (`Recipe`, `PrintJob`, `Printer`, `RelaySetupLink`, `User`, `Invite`)
- **Controllers** (`app/Http/Controllers/`): Thin controllers that delegate to services
- **Middleware**: `EnsurePasskeySetUp`, `EnsurePasskeyRegistrationAllowed`
- **Commands** (`app/Console/Commands/`): `user:invite`, `recipes:export`, `recipes:import`

### Frontend Structure
- **Pages** (`resources/js/Pages/`): Inertia page components
- **Components** (`resources/js/components/`): Reusable Vue components (includes shadcn-vue in `ui/`)
- **Layouts** (`resources/js/Layouts/`): Layout components

### Key Domain Models
- `Recipe` — The core entity. Stores raw scraped content and parsed JSON for each of the three sections (shopping_list, mise_en_place, cooking_steps)
- `PrintJob` — Tracks print requests. Links a recipe to a printer via `printer_id` with status tracking (completed/failed)
- `RelaySetupLink` - A single-use, 15 minute setup code (stored only as a SHA-256 hash) for a printer. Redeemed by the public, CSRF-exempt `POST /relay-setup/{code}` (throttle `relay-setup`, 10 per minute per IP), which returns the printer's token as JSON or a uniform 404. Admins create links with `printers.setupLink`.
- `Printer` - A printer reached through receipt-relay. Fields: name, `endpoint_url` (relay base URL), `shim_token` (encrypted; app-generated when created via a setup link, flagged by `shim_token_generated`), `relay_set_up_at`, `cf_access_client_id`, `cf_access_client_secret` (encrypted), paper_width, condensed, is_default. Secrets are write-only in the UI.
- `User` / `Invite` - Household members (passkey login, `is_admin`) and their single-use invite links.

### Recipe Data Flow
```
URL → RecipeScraperService (scrape + extract) → RecipeParserService (Claude API) → Recipe model (store) → PrintJob → ReceiptFormatterService::render() (bytes) → PrintShimClient (HTTPS POST /print) → Cloudflare Tunnel → receipt-relay → Printer
```

### Print Job State Machine
```
completed / failed (synchronous — no intermediate states)
```

## Key Patterns

### JSON Columns with Array Casts
```php
// Recipe stores structured data as JSON, cast to arrays
protected function casts(): array {
    return [
        'parsed_data' => 'array',
        'shopping_list' => 'array',
        'mise_en_place' => 'array',
        'cooking_steps' => 'array',
    ];
}
```

### Rules Live in PHP, Not SQL

Keep business rules, normalization, and data manipulation in PHP application code. Do not use raw SQL functions (`whereRaw`, `selectRaw`, `DB::raw`), stored procedures, triggers, or SQL-side updates to apply rules unless there is a real advantage, such as a measured performance need. If you choose SQL, say why in a comment.

- Use Eloquent for queries. Plain equality filters, ordering, and locking are fine.
- When values need normalizing before comparison (trimming, case, URL cleanup), load them and compare in PHP with one shared helper, so stored and incoming values follow the same rule.
- SQL functions differ between SQLite (local and tests) and Postgres (production). For example, SQLite `trim()` strips only spaces, while PHP `trim()` also strips tabs and newlines.

```php
// Avoid: rule split between PHP and SQL, and engine-dependent
Recipe::whereNull('source_url')->whereRaw('trim(title) = ?', [trim($title)])->exists();

// Prefer: one PHP rule for both sides (see RecipeArchive::duplicateKey())
$keys[$this->duplicateKey($existing->source_url, $existing->title)] = true;
```

### Enums (No database-level enums)
```php
// Store as string in DB, cast to enum in model
protected function casts(): array {
    return ['status' => PrintJobStatus::class];
}
```

### Dependency Injection
```php
// Use camelCase matching class name
public function store(Request $request, RecipeScraperService $scraper, RecipeParserService $parser) {}
```

### Anthropic SDK Usage
```php
// Use the official anthropic-ai/sdk package
use Anthropic\Client as AnthropicClient;
use Anthropic\Messages\MessageParam;
use Anthropic\Messages\MessageParam\Role;

$client = new AnthropicClient(apiKey: config('services.anthropic.api_key'));
$message = $client->messages->create(
    maxTokens: 16000,
    messages: [
        MessageParam::with(content: $prompt, role: Role::USER),
    ],
    model: 'claude-sonnet-5-5', // temperature is rejected on this model; use outputConfig effort instead
    outputConfig: ['effort' => 'medium'],
    system: $systemPrompt,
);
```

## Documentation

Documentation about how features work is stored in the `docs/` folder. New feature documentation should be added there.

- **`docs/design/`**: Functional design and architecture docs
- **`docs/plans/`**: Date-prefixed implementation plans

### External Library Documentation (Context7 MCP)

When you need documentation for external libraries (Laravel, Vue, Inertia.js, Tailwind, shadcn-vue, escpos-php, etc.), use the Context7 MCP tools:

1. First call `resolve-library-id` with the library name to get the Context7 library ID
2. Then call `query-docs` with that ID and your specific question

## Testing Philosophy

**IMPORTANT:** Tests should protect against regressions and verify business logic. Do NOT write tests that only verify language features or trivial configuration checks.

### What NOT to Test

- **Language features** — Don't test that PHP/JavaScript works as expected
- **Trivial getters/setters** — Don't test simple property access
- **Framework behavior** — Don't test that Laravel/Vue does what it's documented to do

### What TO Test

- **Business logic** — Recipe parsing, ingredient classification (dry/wet), measurement conversion
- **Edge cases** — Malformed recipe URLs, missing JSON-LD data, Claude API error handling
- **Integration points** — Scraper → Parser → Storage flow, print job lifecycle
- **Data transformations** — JSON-LD extraction, ESC/POS formatting, ingredient grouping

### When to Question a Test

- "If I refactor this code, will the test still be valid?" — If not, it's testing implementation details
- "Does this test verify a requirement or just that PHP works?" — Delete if the latter
- "Would this test catch a real bug?" — If not, it's not adding value

### Test Rules

- This Testing Philosophy takes precedence over the generic testing guidance in the Laravel Boost section below. Only test business logic, edge cases, integration points, and data transformations.
- You must not remove any tests or test files from the `tests` directory without approval. These are not temporary or helper files; they are core to the application.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

## Code Style

- **PHP**: PSR-12 (Laravel Pint), PHP 8.5+ features
- **Vue**: Composition API (`<script setup>`), define props with `defineProps`
- **CSS**: Tailwind CSS 4, use shadcn-vue components before custom styling
- **Variable naming**: Use full, descriptive variable names. Avoid abbreviations unless universally understood (e.g., `$id`, `$url`). Write `$recipeText` not `$rt`, `$shoppingList` not `$sl`

## Git Usage

- The working directory is the repo root, so run `git` commands directly without `-C <path>`.

## Worktrees

**All new work happens in a git worktree, never in the main checkout.** Several sessions may work on this repo at the same time, and a shared checkout lets them overwrite each other's files, staged changes, and branch.

- Start new work with `bin/new-worktree <branch-name>` (e.g., `bin/new-worktree feature/receipt-preview`), then work from the path it prints. Worktrees live in `../worktrees/mise-en-place/<branch-with-dashes>`.
- The script branches from the latest `origin/main`, copies `.env` and `.claude/settings.local.json`, installs Composer and npm dependencies, then runs `bin/worktree-setup` (migrations and `npm run build`).
- Each worktree has its own SQLite database, so migrations and test data never touch the main checkout's data.
- Do not switch branches in the main checkout, and leave untracked files there alone. They may belong to another session.
- Clean up after the PR merges with `bin/remove-worktree <branch-name>`.

## Git Workflow

### ⚠️ NEVER COMMIT TO MAIN — NO EXCEPTIONS ⚠️

**Before making ANY commit, verify you are NOT on the `main` branch.** Run `git branch --show-current` and confirm the branch name is NOT `main`. If you are on `main`, create a new branch FIRST. There are absolutely zero scenarios where committing directly to `main` is acceptable.

- The `main` branch is protected. All changes require a pull request.
- **NEVER commit directly to `main`.** Always create a branch and open a PR.
- Before ANY `git commit`, run `git branch --show-current` and abort if on `main`.
- Feature branches: `feature/<short-description>` (e.g., `feature/receipt-preview`)
- Bugfix branches: `bugfix/<short-description>` (e.g., `bugfix/scraper-json-ld-array`)

## Git Commit Messages & Pull Requests

- Do NOT append "Co-Authored-By" lines to commit messages or PR descriptions
- Do NOT include "Generated with" lines or tool attribution in PR descriptions
- Keep commit messages and PR descriptions concise and descriptive

## PR Review Responses

- Always commit and push fixes **before** replying to review comments. Replying first creates a race condition where the reviewer sees "fixed" but the code hasn't changed yet.

## Environment Variables

Key environment variables (see `.env.example`):
- `ANTHROPIC_API_KEY` - Required for recipe parsing via Claude API
- `APP_URL` - Must be the production hostname before anyone registers a passkey (passkeys are bound to it)
- `DB_*` - Postgres in production; `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`
- `MAIL_*` - A real provider in production. `MAIL_MAILER=log` writes invite links into the log.
- `PASSKEYS_USER_HANDLE_SECRET` - Optional, defaults to `APP_KEY`
- Relay endpoint, token, and Cloudflare Access credentials are stored per printer in the database, not in env vars

## Print System Notes

- Printer: Epson TM-T88VI, USB only, plugged into an always-on Raspberry Pi. The Pi exposes it on TCP 9100 (or the relay writes to the USB device directly) behind receipt-relay.
- Printer library: `mike42/escpos-php`, rendering into a `DummyPrintConnector`; the app never opens a connection to the printer itself
- 80mm paper width = ~48 characters at Font A
- Printer endpoint and credentials are configured in the Printers management page. Printing stays synchronous; an offline relay fails immediately and nothing is queued.
- Three auto-cut receipts per print: Shopping List, Mise En Place, Cooking Steps
- Deployment runbook: `docs/deployment.md`. Never run `migrate:rollback` against live data.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
