# Mise En Place - Project Plan

## Context

Recipes (especially from authors like Kenji Lopez-Alt) often list ingredients in a disorganized order — wet mixed with dry, no grouping by cooking step, and no separation between what you need to buy vs. what you need to prep. This project creates a tool that ingests recipes from URLs, uses Claude AI to reformat them into three structured sections (Shopping List, Mise En Place, Cooking Steps), stores them, and prints each section on a thermal receipt printer via auto-cut — giving the cook three separate slips to work from.

## Decisions Made

- **Stack:** Laravel 12 + Inertia.js + Vue 3 + Tailwind CSS 4 + shadcn-vue + SQLite
- **Parsing:** Claude API (LLM-powered) via `anthropic-ai/sdk`
- **Storage:** SQLite
- **Architecture:** Self-hosted app on local server (Raspberry Pi or similar), prints directly to network printers
- **Printer:** Epson TM-T88VI (refurbished) via Ethernet, ESC/POS over TCP port 9100
- **PHP printer library:** `mike42/escpos-php` (server-side formatting + direct network printing)
- **Print flow:** Synchronous direct printing via ReceiptFormatterService and NetworkPrintConnector

## Architecture Overview

```
┌──────────────────────────────────────┐
│   Raspberry Pi / Local Server        │
│                                      │
│   ┌──────────────────────────────┐   │
│   │  Laravel + Inertia/Vue App   │   │
│   │                              │   │
│   │  Recipe UI    Claude API     │   │
│   │  Recipe DB    Print System   │   │
│   │  (SQLite)     (ESC/POS)      │   │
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

## Phases

### Phase 1: Project Scaffolding & Core Data Model ✅

Initialized Laravel + Inertia/Vue app with SQLite. Created `recipes`, `print_jobs`, and `print_agents` tables with Eloquent models and migrations.

### Phase 2: Recipe Ingestion & AI Parsing ✅

Built `RecipeScraperService` (URL scraping, JSON-LD extraction, DOM fallback) and `RecipeParserService` (Claude API integration). Recipes are parsed into Shopping List, Mise En Place, and Cooking Steps sections stored as JSON.

### Phase 3: Recipe Management UI ✅

Built Inertia/Vue pages: Add Recipe (URL input with loading state), Recipe Library (search + grid), Recipe Detail (3-section layout with print/re-parse/delete). Includes a monospace receipt preview component.

### Phase 4: ESC/POS Print Formatting ✅

Built `ReceiptFormatterService` using `mike42/escpos-php`. 80mm paper layout (48 chars, Font A), bold/double-height headers, centered section titles, auto-cut between sections. Two-level API: `printAll`/`printSection` (manage lifecycle) and `formatAll`/`formatSection` (for testing with DummyPrintConnector).

### Phase 5: Print Agent System ✅ (later refactored)

Originally built a Node.js print agent connecting via WebSocket (Laravel Reverb). This was later replaced in the self-hosted refactor (see below).

### Phase 6: Printer Management UI ✅ (later refactored)

Originally built to manage print agents. Later refactored to manage printers directly (see below).

### Self-Hosted Refactor ✅

Replaced the two-part architecture (cloud app + Raspberry Pi print agent) with a single self-hosted app. The app now runs on the local server and prints directly to network printers via TCP. Key changes: removed Node.js print agent, WebSocket/Reverb infrastructure, and broadcast events. Added `Printer` model (name, ip_address, port, paper_width), `NetworkPrintConnector` for direct TCP printing, and updated `PrinterController` to manage printers with add/delete/set-default/test-print. Print jobs are now synchronous (completed/failed, no intermediate states).

### Phase 7: Polish & Quality of Life

**Goal:** Improve the experience based on real usage.

1. Recipe import from other formats (copy/paste text, not just URL)
2. Favorite/tag recipes
3. Print history
4. Mobile-responsive UI (likely using the app from a phone in the kitchen)
5. Offline recipe viewing (PWA or cached recipes)
6. Dark mode (kitchen use)

## Print Job State Machine

```
completed / failed (synchronous — no intermediate states)
```

## Hardware Shopping List

| Item | Model | Est. Price | Notes |
|---|---|---|---|
| Thermal Printer | Epson TM-T88VI (refurbished, Ethernet) | $150-200 | Check eBay, POSGuys.com. Ensure it includes power supply. |
| Raspberry Pi | Pi 4 or Pi 5 (2GB+ RAM) | $35-75 | Any Pi with Ethernet/WiFi works. Pi Zero 2W is also viable. |
| Thermal Paper | 80mm x 230ft rolls | ~$5/roll | Standard receipt paper. Buy a multi-pack. |
| Ethernet Cable | Cat5e/Cat6 | ~$5 | For printer connection (more reliable than WiFi) |
