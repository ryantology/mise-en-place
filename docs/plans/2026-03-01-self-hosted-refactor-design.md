# Self-Hosted Architecture Refactor

## Context

The current architecture splits the system into two parts: a cloud-hosted Laravel app and a Raspberry Pi print agent (Node.js) that connects via WebSocket. This design consolidates everything into a single self-hosted Laravel application that runs on the same network as the printer and connects directly.

## Architecture

```
              ┌─── (optional) ───┐
              │ Cloudflare Tunnel │
              │  (cloudflared)    │
              └────────┬──────────┘
                       │
                       ▼
┌──────────────────────────────────────┐
│   Raspberry Pi / Local Server        │
│                                      │
│   ┌──────────────────────────────┐   │
│   │  Laravel + Inertia/Vue App   │   │
│   │                              │   │
│   │  Recipe UI    Claude API     │   │
│   │  Recipe DB    Print System   │   │
│   │  (SQLite)     (ESC/POS)     │   │
│   └──────────────┬───────────────┘   │
│                  │                   │
└──────────────────┼───────────────────┘
                   │ Raw TCP port 9100
                   ▼
         ┌───────────────────┐
         │  Epson TM-T88VI   │
         │  (Ethernet)       │
         └───────────────────┘
```

The app serves HTTP on localhost. A Cloudflare tunnel can optionally expose it to the internet for remote recipe management.

## Data Model

### Printer (replaces PrintAgent)

| Column | Type | Notes |
|--------|------|-------|
| id | bigint | Primary key |
| name | string | User-friendly name (e.g., "Kitchen Printer") |
| ip_address | string | Printer's IP on the local network |
| port | integer | TCP port, default 9100 |
| paper_width | integer | Paper width in mm (80 or 58), default 80 |
| is_default | boolean | One printer marked as default |
| created_at | timestamp | |
| updated_at | timestamp | |

Dropped from PrintAgent: `api_token`, `status`, `last_seen_at`.

### PrintJob

| Column | Type | Notes |
|--------|------|-------|
| id | bigint | Primary key |
| recipe_id | foreignId | FK to recipes |
| printer_id | foreignId | FK to printers (renamed from print_agent_id) |
| status | string | `completed` or `failed` |
| section | string | `shopping_list`, `mise_en_place`, `cooking_steps`, or `all` |
| error_message | text | Failure reason if failed |
| requested_at | timestamp | When print was triggered |
| completed_at | timestamp | When print finished |

Status simplified from 4 states (pending/sent/completed/failed) to 2 (completed/failed). Printing is synchronous — no intermediate states needed.

## Print Flow

```
User clicks Print
  → Controller resolves Printer (specified or default)
  → Create PrintJob record
  → ReceiptFormatterService prints via NetworkPrintConnector(ip, port)
  → On success: mark job completed, flash success
  → On failure: mark job failed with error_message, flash error
  → Return response to user
```

Line width is derived from the printer's `paper_width` (80mm → 48 chars, 58mm → 32 chars) instead of a hardcoded constant.

## Code Removals

### Entire directories
- `print-agent/` — Node.js agent replaced by direct printing

### Backend files
- `app/Events/PrintJobCreated.php` — WebSocket broadcast event
- `app/Http/Middleware/AuthenticatePrintAgent.php` — Bearer token auth
- `app/Http/Controllers/PrintAgentApiController.php` — Agent status API

### Routes
- `routes/api.php` — Agent API routes

### Config
- `config/reverb.php` — WebSocket server config

### Packages
- `laravel/reverb` (composer)
- `pusher/pusher-php-server` (composer)

### Artisan commands
- `make:print-agent` (if exists)

## Code Modifications

### PrinterController
- Rename `PrintAgent` references to `Printer`
- `store()` accepts `name`, `ip_address`, `port`, `paper_width`
- `index()` shows IP:port instead of online/offline status
- `testPrint()` calls `ReceiptFormatterService` directly
- No token generation or display

### RecipeController::print()
- Resolve printer, create PrintJob, call `ReceiptFormatterService` directly
- Handle success/failure synchronously

### Printers/Index.vue
- Add Printer modal: name, IP address, port, paper width fields
- Printer cards show IP:port, paper width
- Remove online/offline badges, token display, token copy flow

### ReceiptFormatterService
- Derive line width from printer's `paper_width` instead of hardcoded constant
- Add convenience method for network printing with a Printer model

### PrintJobStatus enum
- Simplify to `Completed` and `Failed` (drop `Pending` and `Sent`)

## Cloudflare Tunnel (Optional)

The tunnel is opt-in. The app works fully on the local network without it.

- **Trusted proxies:** Configure Laravel's `TrustProxies` middleware for Cloudflare IP ranges when tunneled. Leave empty for local-only use.
- **Health check:** `GET /health` endpoint (no auth) returns app status. Useful for both tunnel monitoring and local health checks.
- **APP_URL:** Defaults to local address. Set to Cloudflare domain only if tunneled.
- **Deployment docs:** `docs/deployment.md` covers Pi setup, Laravel server, and tunnel as an optional section.
