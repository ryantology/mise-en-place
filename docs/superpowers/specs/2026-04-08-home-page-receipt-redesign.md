# Home Page Redesign - Receipt Tape

## Concept

Redesign the home page from a marketing landing page to a functional dashboard styled as a thermal receipt. The UI echoes the app's output medium - a receipt printer. The page is utilitarian: it shows recent recipes and provides navigation. No sales pitch.

A centered "receipt" element sits on a cool steel background with perforated edges, monospace typography, dashed separators, and dotted leaders between recipe names and dates.

## Aesthetic Direction

- **Metaphor:** Thermal receipt tape. The page looks like what the app produces.
- **Palette:** Cool steel (blue-gray). No warm/beige tones. The previous warm hue 80 palette is replaced entirely with cool hue ~260.
- **Typography:** DM Mono (monospace) for all UI text. DM Serif Display for the brand name only. Instrument Sans is removed.
- **Mood:** Precise, functional, distinctive. A kitchen tool, not a product page.

## Palette

| Token | Value | Description |
|-------|-------|-------------|
| background | `oklch(0.91 0.006 260)` / ~#e2e4e8 | Cool steel page background |
| foreground | `oklch(0.13 0.008 260)` / ~#1a1c22 | Dark charcoal with blue cast |
| card | `oklch(0.97 0.004 260)` / ~#f6f7f9 | Receipt paper - near-white, cool |
| card-foreground | `oklch(0.13 0.008 260)` / ~#1a1c22 | Same as foreground |
| muted | `oklch(0.92 0.006 260)` | Muted background |
| muted-foreground | `oklch(0.58 0.008 260)` / ~#8a8e9a | Steel gray for labels, dates |
| border | `oklch(0.82 0.006 260)` / ~#c8cad0 | Dashed lines, borders |
| input | `oklch(0.82 0.006 260)` | Input borders |
| ring | `oklch(0.65 0.008 260)` | Focus ring |
| primary | `oklch(0.20 0.008 260)` | Dark steel for buttons |
| primary-foreground | `oklch(0.97 0.004 260)` | Light text on primary |
| secondary | `oklch(0.92 0.006 260)` | Secondary backgrounds |
| secondary-foreground | `oklch(0.20 0.008 260)` | Text on secondary |
| accent | `oklch(0.92 0.006 260)` | Accent backgrounds |
| accent-foreground | `oklch(0.20 0.008 260)` | Text on accent |
| popover | `oklch(0.97 0.004 260)` | Popover background |
| popover-foreground | `oklch(0.13 0.008 260)` | Popover text |
| destructive | `oklch(0.577 0.245 27.325)` | Unchanged - red for delete actions |

## Typography

- **Brand name:** `font-display` - DM Serif Display, Georgia, serif
- **Body/UI:** `font-sans` replaced with `font-mono` - DM Mono, Courier New, monospace. This becomes the default body font.
- **Labels:** Uppercase, letter-spacing 2px, 10px size, muted-foreground color
- **Google Fonts:** Replace the Instrument Sans import with DM Mono. Keep DM Serif Display.

## Page Structure

### Navbar (AppLayout.vue)

Minimal monospace navigation. The brand name is removed from the navbar (it lives on the receipt now). Just links:

- Recipes | Add Recipe | Printers
- Centered, uppercase, letterspaced, small
- Same steel background as the page - no border or shadow needed
- Font: DM Mono

### Home Page (Home.vue)

A single centered receipt element. No hero, no feature cards, no how-it-works, no bottom CTA.

**Receipt element:**
- Max-width: ~380-400px, centered on the page
- Background: card color (near-white cool)
- Perforated edges top and bottom via CSS `repeating-linear-gradient`
- Subtle box-shadow to lift off steel background

**Receipt contents (top to bottom):**

1. **Brand** - "Mise En Place" in DM Serif Display, centered, ~26px
2. **Tagline** - "Every ingredient, in its place." in small muted mono (~11px)
3. **Dashed separator** - 1px dashed border in border color
4. **Section label** - "RECENT RECIPES" uppercase, letterspaced, muted
5. **Recipe list** - 5 most recent recipes. Each row: recipe title (left), dotted leader (middle), date MM/DD (right). Each row links to the recipe's show page.
6. **Dashed separator**
7. **Footer stats** - "N recipes - M printers" centered, small, muted

**Empty state (no recipes):**
Same receipt structure. Recipe list area shows "No recipes yet" centered in muted text. Footer shows "0 recipes - 0 printers".

### Data Requirements

The Home page needs:
- `recentRecipes`: array of the 5 most recent recipes with `id`, `title`, `created_at` (or `updated_at`)
- `recipeCount`: total number of recipes
- `printerCount`: total number of printers

These are passed via Inertia from the `/` route closure in `routes/web.php`.

## Files Changed

| File | Change |
|------|--------|
| `resources/css/app.css` | Replace warm palette with cool steel tokens. Change `--font-sans` to DM Mono. |
| `resources/views/app.blade.php` | Replace Instrument Sans Google Font link with DM Mono. Keep DM Serif Display. |
| `resources/js/Layouts/AppLayout.vue` | Remove brand name from nav. Monospace nav links, centered. Remove shadow. |
| `resources/js/Pages/Home.vue` | Complete rewrite - receipt layout replacing marketing page. |
| `routes/web.php` | Update the `/` route closure to pass recentRecipes, recipeCount, printerCount to the Home page. |

## Files NOT Changed

- `resources/js/Pages/Recipes/Index.vue` - inherits new palette and font via CSS tokens
- `resources/js/Pages/Recipes/Create.vue` - same
- `resources/js/Pages/Recipes/Show.vue` - same
- `resources/js/Pages/Printers/Index.vue` - same
- Dark mode tokens - left unchanged (not a priority for this redesign)

## Responsive Behavior

- Receipt max-width is ~380-400px with `max-width: 95vw` fallback for very small screens
- Receipt is always centered on the page
- Nav links wrap naturally on small screens
- No breakpoint-specific changes needed - the receipt is narrow enough to work everywhere
