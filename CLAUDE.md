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

Mise En Place is a recipe formatting tool that ingests recipes from URLs, uses Claude AI to reformat them into three structured sections (Shopping List, Mise En Place, Cooking Steps), stores them, and prints each section to a thermal receipt printer via auto-cut. The app is self-hosted on a local server (Raspberry Pi or similar) and prints directly to network printers via TCP. A Cloudflare tunnel can optionally expose the app to the internet.

**Stack:** Laravel 13 + Inertia.js + Vue 3 + Tailwind CSS 4 + shadcn-vue + SQLite

## Common Commands

```bash
# Development
php artisan serve           # Laravel dev server
npm run dev                 # Vite dev server (run alongside artisan serve)
npm run build               # Production build

# Database
php artisan migrate         # Run migrations
php artisan migrate:fresh   # Reset and re-run all migrations

# Testing
php artisan test                              # Run all tests
php artisan test tests/Feature/SomeTest.php   # Run a single test file
php artisan test --filter="test name here"    # Run a single test by name

# Code formatting
./vendor/bin/pint           # PHP formatting (Laravel Pint / PSR-12)

# Artisan helpers
php artisan tinker          # Interactive REPL
php artisan route:list      # Show all registered routes
```

## Architecture

### Self-Hosted Architecture

A single Laravel + Inertia/Vue application that runs on a local server (Raspberry Pi, Linux box, or macOS machine). The app manages recipes, parses them via the Claude API, and prints directly to network printers over TCP. No separate print agent or WebSocket infrastructure is needed.

### Backend Structure
- **Services** (`app/Services/`): Business logic
  - `RecipeScraperService` — URL scraping, JSON-LD extraction, DOM parsing
  - `RecipeParserService` — Claude API integration for recipe formatting
  - `ReceiptFormatterService` — Recipe data to ESC/POS commands, handles direct network printing via `NetworkPrintConnector`
- **Models** (`app/Models/`): Eloquent models with JSON cast fields
- **Controllers** (`app/Http/Controllers/`): Thin controllers that delegate to services

### Frontend Structure
- **Pages** (`resources/js/Pages/`): Inertia page components
- **Components** (`resources/js/components/`): Reusable Vue components (includes shadcn-vue in `ui/`)
- **Layouts** (`resources/js/Layouts/`): Layout components

### Key Domain Models
- `Recipe` — The core entity. Stores raw scraped content and parsed JSON for each of the three sections (shopping_list, mise_en_place, cooking_steps)
- `PrintJob` — Tracks print requests. Links a recipe to a printer via `printer_id` with status tracking (completed/failed)
- `Printer` — A network printer on the local network. Stores name, ip_address, port, paper_width, and is_default flag.

### Recipe Data Flow
```
URL → RecipeScraperService (scrape + extract) → RecipeParserService (Claude API) → Recipe model (store) → PrintJob → ReceiptFormatterService → NetworkPrintConnector → Printer (TCP)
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

## Code Style

- **PHP**: PSR-12 (Laravel Pint), PHP 8.5+ features
- **Vue**: Composition API (`<script setup>`), define props with `defineProps`
- **CSS**: Tailwind CSS 4, use shadcn-vue components before custom styling
- **Variable naming**: Use full, descriptive variable names. Avoid abbreviations unless universally understood (e.g., `$id`, `$url`). Write `$recipeText` not `$rt`, `$shoppingList` not `$sl`

## Git Usage

- The working directory is the repo root, so run `git` commands directly without `-C <path>`.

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
- `ANTHROPIC_API_KEY` — Required for recipe parsing via Claude API
- Cloudflare tunnel configuration is optional and external to the app

## Print System Notes

- Printer: Epson TM-T88VI (refurbished, Ethernet) — ESC/POS over raw TCP port 9100
- Printer library: `mike42/escpos-php`
- 80mm paper width = ~48 characters at Font A
- App connects directly to printers via TCP. Printer IP/port configured in the Printers management page.
- Three auto-cut receipts per print: Shopping List, Mise En Place, Cooking Steps

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.5
- inertiajs/inertia-laravel (INERTIA_LARAVEL) - v2
- laravel/framework (LARAVEL) - v12
- laravel/prompts (PROMPTS) - v0
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- phpunit/phpunit (PHPUNIT) - v11
- @inertiajs/vue3 (INERTIA_VUE) - v2
- vue (VUE) - v3
- @laravel/echo-vue (ECHO_VUE) - v2
- laravel-echo (ECHO) - v2
- tailwindcss (TAILWINDCSS) - v4

## Skills Activation

This project has domain-specific skills available. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

- `laravel-best-practices` — Apply this skill whenever writing, reviewing, or refactoring Laravel PHP code. This includes creating or modifying controllers, models, migrations, form requests, policies, jobs, scheduled commands, service classes, and Eloquent queries. Triggers for N+1 and query performance issues, caching strategies, authorization and security patterns, validation, error handling, queue and job configuration, route definitions, and architectural decisions. Also use for Laravel code reviews and refactoring existing Laravel code to follow best practices. Covers any task involving Laravel backend PHP code patterns.
- `inertia-vue-development` — Develops Inertia.js v2 Vue client-side applications. Activates when creating Vue pages, forms, or navigation; using <Link>, <Form>, useForm, or router; working with deferred props, prefetching, or polling; or when user mentions Vue with Inertia, Vue pages, Vue forms, or Vue navigation.
- `tailwindcss-development` — Always invoke when the user's message includes 'tailwind' in any form. Also invoke for: building responsive grid layouts (multi-column card grids, product grids), flex/grid page structures (dashboards with sidebars, fixed topbars, mobile-toggle navs), styling UI components (cards, tables, navbars, pricing sections, forms, inputs, badges), adding dark mode variants, fixing spacing or typography, and Tailwind v3/v4 work. The core use case: writing or fixing Tailwind utility classes in HTML templates (Blade, JSX, Vue). Skip for backend PHP logic, database queries, API routes, JavaScript with no HTML/CSS component, CSS file audits, build tool configuration, and vanilla CSS.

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

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.
- To check environment variables, read the `.env` file directly.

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

=== tests rules ===

# Test Enforcement

- Follow the project's Testing Philosophy (above) — only test business logic, edge cases, integration points, and data transformations. Do not write tests for trivial changes, language features, or framework behavior.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v2

- Use all Inertia features from v1 and v2. Check the documentation before making changes to ensure the correct approach.
- New features: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.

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

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== laravel/v12 rules ===

# Laravel 12

- CRITICAL: ALWAYS use `search-docs` tool for version-specific Laravel documentation and updated code examples.
- Since Laravel 11, Laravel has a new streamlined file structure which this project uses.

## Laravel 12 Structure

- In Laravel 12, middleware are no longer registered in `app/Http/Kernel.php`.
- Middleware are configured declaratively in `bootstrap/app.php` using `Application::configure()->withMiddleware()`.
- `bootstrap/app.php` is the file to register middleware, exceptions, and routing files.
- `bootstrap/providers.php` contains application specific service providers.
- The `app/Console/Kernel.php` file no longer exists; use `bootstrap/app.php` or `routes/console.php` for console configuration.
- Console commands in `app/Console/Commands/` are automatically available and do not require manual registration.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.
- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should cover all happy paths, failure paths, and edge cases.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

## Running Tests

- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
