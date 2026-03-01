# Phase 6: Printer Management UI — Design

## Goal

Manage print agents (printers) from the web UI instead of only via artisan commands.

## Scope

- Create, list, delete printers
- View online/offline status
- Set default printer
- Test print
- View recent job history per printer

Printer compatibility registry dropped (YAGNI — static docs if needed later).

## User-Facing Language

The UI calls them "Printers" since each agent maps to one printer. The underlying model stays `PrintAgent`.

## Page Structure

Single page at `/printers` with a "Printers" link in the navbar.

### Add Printer

"Add Printer" button opens a modal with a name input. After creation, the modal displays the API token and agent ID so the user can copy them into the Pi's `.env` file.

### Printer Cards

One card per printer showing:

- **Name** and **ID**
- **Default badge** if this is the default printer
- **Status indicator** — online (green) if `last_seen_at` is within the last 2 minutes, offline (gray) otherwise
- **Quick actions:**
  - Set as Default (if not already default)
  - Test Print — sends a test job through the full pipeline
  - Delete — with confirmation dialog

### Recent Jobs

Each printer card has an expandable "Recent Jobs" section showing the latest 10 print jobs:

- Recipe title
- Status (pending / sent / completed / failed)
- Requested and completed timestamps

## Routes

| Method | Path | Action |
|--------|------|--------|
| GET | `/printers` | List all printers (Inertia page) |
| POST | `/printers` | Create a new printer |
| DELETE | `/printers/{printAgent}` | Remove a printer |
| PATCH | `/printers/{printAgent}/default` | Set as default printer |
| POST | `/printers/{printAgent}/test-print` | Queue a test print job |

## Controller

`PrinterController` — handles all five routes. Job history loaded via `PrintAgent::with('printJobs')` limited to latest 10 per printer.

## Test Print

Creates a `PrintJob` with hardcoded sample recipe data (title: "Test Print", a few items in each section). Dispatches `PrintJobCreated` event through the standard pipeline to verify WebSocket delivery, ESC/POS formatting, and printer output.

## No New Models or Migrations

`PrintAgent` and `PrintJob` already have all required fields. Status is derived from `last_seen_at` (no new column needed).
