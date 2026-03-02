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

**Stack:** Laravel 12 + Inertia.js + Vue 3 + Tailwind CSS 4 + shadcn-vue + SQLite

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
use Anthropic\Messages\Model;

$client = new AnthropicClient(apiKey: config('services.anthropic.api_key'));
$message = $client->messages->create(
    maxTokens: 4096,
    messages: [
        MessageParam::with(content: $prompt, role: Role::USER),
    ],
    model: Model::CLAUDE_SONNET_4_5,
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
