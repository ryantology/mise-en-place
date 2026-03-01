# Mise En Place - Project Plan

## Context

Recipes (especially from authors like Kenji Lopez-Alt) often list ingredients in a disorganized order — wet mixed with dry, no grouping by cooking step, and no separation between what you need to buy vs. what you need to prep. This project creates a tool that ingests recipes from URLs, uses Claude AI to reformat them into three structured sections (Shopping List, Mise En Place, Cooking Steps), stores them, and prints each section on a thermal receipt printer via auto-cut — giving the cook three separate slips to work from.

## Decisions Made

- **Stack:** Laravel + Inertia.js + Vue.js
- **Parsing:** Claude API (LLM-powered)
- **Storage:** SQLite
- **Architecture:** Cloud-hosted app + Raspberry Pi print agent on local network
- **Printer:** Epson TM-T88VI (refurbished) via Ethernet, ESC/POS over TCP port 9100
- **Printer library:** `mike42/escpos-php`

## Architecture Overview

```
┌─────────────────────────────────────┐
│         Laravel + Inertia/Vue       │
│         (Cloud: Fly.io/Forge)       │
│                                     │
│  ┌───────────┐  ┌────────────────┐  │
│  │ Recipe UI │  │ Claude API     │  │
│  │ (Vue/     │  │ Integration    │  │
│  │  Inertia) │  │ (parse/format) │  │
│  └───────────┘  └────────────────┘  │
│  ┌───────────┐  ┌────────────────┐  │
│  │ Recipe DB │  │ Print Job API  │  │
│  │ (SQLite)  │  │ (queue jobs)   │  │
│  └───────────┘  └────────────────┘  │
└──────────────────┬──────────────────┘
                   │ HTTPS (poll or webhook)
                   ▼
┌──────────────────────────────────────┐
│  Raspberry Pi Print Agent            │
│  (Laravel Zero or lightweight PHP)   │
│                                      │
│  ┌────────────────────────────────┐  │
│  │ Polls cloud API for print jobs │  │
│  │ Renders ESC/POS commands       │  │
│  │ Sends to printer via TCP:9100  │  │
│  └────────────────┬───────────────┘  │
└───────────────────┼──────────────────┘
                    │ Raw TCP port 9100
                    ▼
          ┌───────────────────┐
          │  Epson TM-T88VI   │
          │  (Ethernet)       │
          └───────────────────┘
```

## High-Level Phases

### Phase 1: Project Scaffolding & Core Data Model
**Goal:** Get a working Laravel + Inertia/Vue app with recipe storage.

1. Initialize Laravel project with Inertia.js + Vue 3 + Tailwind CSS
2. Configure SQLite database
3. Create database schema:
   - `recipes` table (id, title, source_url, original_html, raw_text, parsed_data JSON, shopping_list JSON, mise_en_place JSON, cooking_steps JSON, created_at, updated_at)
   - `print_jobs` table (id, recipe_id, status [pending/printing/completed/failed], section [shopping_list/mise_en_place/cooking_steps/all], requested_at, completed_at)
   - `print_agents` table (id, name, api_token, status, last_seen_at) — registered Pi agents that poll for jobs
4. Create Eloquent models + migrations
5. Basic route structure and layout

### Phase 2: Recipe Ingestion & AI Parsing
**Goal:** Accept a URL, scrape the recipe, and use Claude to parse it into structured sections.

1. **URL Scraping Service**
   - Accept a recipe URL from the user
   - Scrape the page content (use `symfony/dom-crawler` or similar)
   - Extract recipe text (look for JSON-LD `schema.org/Recipe` first, fall back to full-page text)

2. **Claude API Integration**
   - Create a `RecipeParserService` that sends scraped recipe text to Claude API
   - Design a detailed prompt that instructs Claude to:
     - Extract all ingredients with quantities
     - Classify each ingredient as dry or wet
     - Provide weight equivalents where appropriate (e.g., "1 cup flour" → "1 cup / 120g flour")
     - Group ingredients by cooking step
     - Separate shopping list items (raw, unprepped) from mise en place items (prepped/measured)
     - Number cooking steps and cross-reference to mise en place groups
   - Parse Claude's structured response (JSON) into the three sections
   - Store the parsed recipe in SQLite

3. **Prompt Engineering**
   - Build and iterate on a system prompt that reliably produces:
     - **Shopping List:** Ingredients grouped by store section (produce, dairy, pantry, meat, etc.), raw/unprocessed form
     - **Mise En Place:** Ingredients grouped by cooking step number, ordered dry-first then wet, sorted largest-to-smallest measurement within each group, with both volume and weight
     - **Cooking Steps:** Numbered instructions referencing mise en place groups

### Phase 3: Recipe Management UI
**Goal:** Build the Inertia/Vue interface for managing recipes.

1. **Add Recipe page**
   - URL input form
   - "Parse Recipe" button → shows loading state while Claude processes
   - Preview of parsed result in 3-section layout
   - Edit/adjust capability before saving
   - "Save Recipe" button

2. **Recipe Library page**
   - List of saved recipes with search/filter
   - Click to view a recipe in formatted 3-section view

3. **Recipe Detail page**
   - Display Shopping List, Mise En Place, and Cooking Steps in a clean layout
   - "Print" button (print all 3 sections, or individual sections)
   - "Re-parse" button to re-run Claude if the recipe needs adjustment
   - Edit capability for manual tweaks

4. **Print Preview**
   - Show a receipt-style preview of what will be printed (monospace, narrow width simulating 80mm paper)

### Phase 4: ESC/POS Print Formatting
**Goal:** Convert structured recipe data into printer-ready ESC/POS commands.

1. **Receipt Layout Engine**
   - Create a `ReceiptFormatter` service that takes recipe data and generates ESC/POS commands using `mike42/escpos-php`
   - Layout rules for 80mm paper (~48 characters wide at Font A):
     - **Header:** Recipe title (bold, double-height)
     - **Section title:** e.g., "SHOPPING LIST" (bold, centered)
     - **Categories:** Store section headers (underlined)
     - **Ingredients:** Left-aligned with quantities
     - **Step numbers:** Bold step numbers with ingredient group references
   - Auto-cut between each of the 3 sections

2. **Three Receipt Sections:**
   - Receipt 1: **Shopping List** — grouped by store section, raw ingredient names + quantities
   - Receipt 2: **Mise En Place** — grouped by step number, dry first then wet, sorted by measurement size, weight + volume
   - Receipt 3: **Cooking Steps** — numbered instructions with step references

### Phase 5: Raspberry Pi Print Agent
**Goal:** Build a lightweight service that runs on a Pi, polls for print jobs, and sends them to the printer.

1. **Agent Options (choose one):**
   - **Option A: Laravel Zero CLI app** — A stripped-down Laravel console app. Familiar if you know Laravel. Runs as a systemd service.
   - **Option B: Simple PHP script** — Minimal dependencies. Just cURL to poll the API + `mike42/escpos-php` for printing.

2. **Agent Behavior:**
   - Configured locally with: printer IP/port, cloud API URL, API token
   - On startup, heartbeat to cloud API (agent online, ready)
   - Poll the cloud API every N seconds for pending print jobs
   - When a job is found: download the recipe data, render ESC/POS commands, send to printer via TCP (using locally-configured printer address)
   - Report job status back to the cloud API (success/failure)
   - Handle printer errors gracefully (paper out, offline, etc.)
   - All printer connection details stay on the agent — the cloud app never needs to know the printer's IP

3. **Pi Setup:**
   - Raspberry Pi OS Lite (headless)
   - PHP 8.2+ installed
   - Agent runs as a systemd service (auto-start on boot)
   - Connected to same network as the printer

### Phase 6: Printer Compatibility Registry & Agent Management
**Goal:** Track compatible printer models and manage print agents.

1. **Printer compatibility database** (reference/documentation, not connected devices)
   - Seed with known-compatible models (Epson TM-T88VI, TM-T88VII, TM-T20III, Star TSP143IV, etc.)
   - Store model-specific info: paper width, max speed, ESC/POS compatibility notes
   - Serves as a buyer's guide — "which printers work with this project?"

2. **Agent management UI**
   - View registered print agents and their status (online/offline via heartbeat)
   - Generate API tokens for new agents
   - Test print button (queues a test job for the agent to pick up)
   - The agent itself owns the printer IP/port/config locally on the Pi

### Phase 7: Polish & Quality of Life
**Goal:** Improve the experience based on real usage.

1. Recipe import from other formats (copy/paste text, not just URL)
2. Favorite/tag recipes
3. Print history
4. Mobile-responsive UI (likely using the app from a phone in the kitchen)
5. Offline recipe viewing (PWA or cached recipes)
6. Dark mode (kitchen use)

## File Structure (Planned)

```
mise-en-place/
├── app/
│   ├── Models/
│   │   ├── Recipe.php
│   │   ├── PrintJob.php
│   │   └── PrintAgent.php
│   ├── Services/
│   │   ├── RecipeScraperService.php    # URL → raw recipe text
│   │   ├── RecipeParserService.php     # Claude API integration
│   │   ├── ReceiptFormatterService.php # Recipe data → ESC/POS
│   │   └── PrintService.php           # Print job management
│   └── Http/Controllers/
│       ├── RecipeController.php
│       ├── PrintController.php
│       └── AgentController.php
├── resources/js/
│   ├── Pages/
│   │   ├── Recipes/Index.vue          # Recipe library
│   │   ├── Recipes/Create.vue         # Add recipe (URL input)
│   │   ├── Recipes/Show.vue           # Recipe detail + print
│   │   └── Agents/Index.vue            # Print agent management
│   └── Components/
│       ├── ShoppingList.vue
│       ├── MiseEnPlace.vue
│       ├── CookingSteps.vue
│       └── ReceiptPreview.vue
├── database/
│   └── migrations/
├── print-agent/                        # Raspberry Pi agent (separate package)
│   ├── agent.php                       # Main polling loop
│   ├── composer.json                   # mike42/escpos-php dependency
│   └── config.php                      # Printer IP, API key, poll interval
└── docker-compose.yml                  # Local dev environment
```

## Hardware Shopping List

| Item | Model | Est. Price | Notes |
|---|---|---|---|
| Thermal Printer | Epson TM-T88VI (refurbished, Ethernet) | $150-200 | Check eBay, POSGuys.com. Ensure it includes power supply. |
| Raspberry Pi | Pi 4 or Pi 5 (2GB+ RAM) | $35-75 | Any Pi with Ethernet/WiFi works. Pi Zero 2W is also viable. |
| Thermal Paper | 80mm x 230ft rolls | ~$5/roll | Standard receipt paper. Buy a multi-pack. |
| Ethernet Cable | Cat5e/Cat6 | ~$5 | For printer connection (more reliable than WiFi) |

## Phase 5 Implementation Plan

### Context

Phases 1-4 are complete. The cloud app can scrape recipes, parse them with Claude, store them, and format ESC/POS commands. The missing piece is the real-time connection between the cloud app and a print agent running on a Raspberry Pi, plus the agent itself.

### Key Decisions

- **Agent runtime: Node.js** — Lighter than PHP for a long-running daemon on a Pi. Better WebSocket client support. npm makes dependency management simple.
- **Connection: WebSocket via Laravel Reverb** — Agent opens a persistent connection to the cloud. Cloud pushes jobs instantly when queued. No polling delay, no wasted requests. Disconnect = agent offline.
- **Auth: Custom middleware (not Sanctum)** — Agent authenticates with its 64-char Bearer token from `print_agents.api_token`. Simple custom middleware, no extra packages.
- **Job assignment: Per-printer queues with default printer** — Each agent maps to one printer. Jobs are assigned to the default agent at creation time. Future: UI can select a specific printer.
- **Job state machine:** `pending` → `sent` (agent received via WebSocket) → `completed` / `failed`

### Step-by-Step Implementation

#### Part A: Cloud-Side — API & WebSocket

**A1. Install Laravel Reverb**
- `php artisan install:broadcasting` (installs Reverb)
- Configure Reverb in `.env` (host, port, app credentials)
- Reverb runs alongside the web server: `php artisan reverb:start`

**A2. Register API routes**
- Create `routes/api.php` with agent REST endpoints (for status updates)
- Modify `bootstrap/app.php` to include `api:` route file

**A3. Auth middleware** — `app/Http/Middleware/AuthenticatePrintAgent.php`
- Check `Authorization: Bearer <token>` header
- Look up `PrintAgent` by token, attach to request
- Return 401 if missing/invalid
- Also used for WebSocket channel auth

**A4. Broadcasting channel auth** — `routes/channels.php`
- Define private channel `agent.{agentId}` with token-based auth
- Agent authenticates via `/broadcasting/auth` using Bearer token

**A5. PrintJobCreated event** — `app/Events/PrintJobCreated.php`
- Broadcasts on `private-agent.{agentId}` channel
- Payload includes full job + recipe data (title, source_url, shopping_list, mise_en_place, cooking_steps)
- Fired when a print job is created in RecipeController

**A6. API controller** — `app/Http/Controllers/PrintAgentApiController.php`
- `PATCH /api/agent/jobs/{printJob}` — Agent reports `sent`/`completed`/`failed` with optional error_message, verifies ownership

**A7. Update RecipeController::print** — Assign job to default agent, fire `PrintJobCreated` event
- Query for default agent (first online agent, or first agent)
- Set `print_agent_id` at job creation time
- Broadcast the event

**A8. Database migration**
- Add index on `print_jobs(print_agent_id, status)` for per-agent queue queries
- Add `is_default` boolean to `print_agents` table

**A9. Artisan command** — `app/Console/Commands/CreatePrintAgent.php`
- `php artisan make:print-agent "Kitchen Pi"` → creates agent, outputs token
- First agent created is automatically set as default

**A10. API & event tests** — `tests/Feature/PrintAgentApiTest.php`
- Auth: no token → 401, bad token → 401, valid token → 200
- Job update: completed sets completed_at, failed stores error_message, wrong agent → 403
- Job creation: assigns to default agent, fires PrintJobCreated event

#### Part B: Print Agent — Node.js (`print-agent/`)

**B1. Directory structure**
```
print-agent/
├── package.json                    # ws, escpos/node-thermal-printer, dotenv
├── agent.js                        # Entry point — connect, listen, print
├── src/
│   ├── config.js                   # Reads .env, validates required keys
│   ├── cloud-client.js             # WebSocket connection + REST status updates
│   └── receipt-printer.js          # ESC/POS formatting + TCP print
├── .env.example                    # CLOUD_WS_URL, CLOUD_API_URL, API_TOKEN, PRINTER_IP, PRINTER_PORT
├── mise-en-place-agent.service     # systemd unit file
└── tests/
    └── receipt-printer.test.js     # Verify ESC/POS output
```

**B2. WebSocket client** (`src/cloud-client.js`)
- Connects to Reverb WebSocket server
- Authenticates with Bearer token
- Subscribes to `private-agent.{agentId}` channel
- Listens for `PrintJobCreated` events
- Sends job status updates via REST (PATCH `/api/agent/jobs/{id}`)
- Auto-reconnects on disconnect with exponential backoff

**B3. Receipt printer** (`src/receipt-printer.js`)
- Takes recipe data (plain JS object from WebSocket message)
- Formats ESC/POS commands using Node ESC/POS library
- Sends to printer via TCP (PRINTER_IP:PRINTER_PORT)
- Three auto-cut receipts: Shopping List, Mise En Place, Cooking Steps
- Formatting mirrors the PHP ReceiptFormatterService layout

**B4. Main entry** (`agent.js`)
- Load config → connect WebSocket → log "connected, waiting for jobs"
- On job received: mark `sent` → format receipt → print → mark `completed`/`failed`
- On disconnect: log warning, auto-reconnect
- On printer error: mark job `failed` with error message

**B5. systemd service** (`mise-en-place-agent.service`)
- Runs as `pi` user, `node agent.js`
- Auto-restarts on crash, logs to journal

### Files Modified/Created

| File | Action |
|------|--------|
| `bootstrap/app.php` | Modified — add API routes, broadcasting |
| `routes/api.php` | New — agent REST endpoints |
| `routes/channels.php` | Modified — add agent channel auth |
| `app/Http/Middleware/AuthenticatePrintAgent.php` | New |
| `app/Http/Controllers/PrintAgentApiController.php` | New |
| `app/Http/Controllers/RecipeController.php` | Modified — assign default agent, fire event |
| `app/Events/PrintJobCreated.php` | New |
| `app/Console/Commands/CreatePrintAgent.php` | New |
| `database/migrations/..._update_print_system.php` | New |
| `tests/Feature/PrintAgentApiTest.php` | New |
| `print-agent/` (entire directory) | New — Node.js agent (~8 files) |
| `.env.example` | Modified — add Reverb config |

### Verification

1. `php artisan test` — all existing + new tests pass
2. `php artisan make:print-agent "Kitchen Pi"` — creates agent, outputs token
3. `php artisan reverb:start` — WebSocket server starts
4. `node print-agent/agent.js` — agent connects, shows "connected, waiting for jobs"
5. Print a recipe from the web UI → agent receives job via WebSocket, prints, reports success
6. Kill agent process → cloud marks agent offline after disconnect

## Verification Plan

1. **Phase 1:** `php artisan migrate` succeeds, can create/read recipes via tinker
2. **Phase 2:** Paste a Kenji recipe URL → get structured JSON back with correct dry/wet classification and step grouping
3. **Phase 3:** Full UI flow: paste URL → preview → save → view in library
4. **Phase 4:** Generate ESC/POS commands and verify via receipt preview (can test with a virtual printer / file output before hardware arrives)
5. **Phase 5:** Pi agent polls API, picks up a print job, sends to printer, receipt comes out in 3 auto-cut sections
6. **End-to-end:** Paste a Serious Eats URL → confirm formatting → hit print → 3 receipts come out of the printer
