# Receipt Format Improvements Design

## Problem

Three issues with the current receipt formatting:

1. **Separator lines overflow** — both on the physical receipt and web preview. The code assumes 48 characters per line for 80mm paper, but the Epson TM-T88VI with Font A (the default) only supports 42 columns. The extra characters wrap to the next line.
2. **Print preview appends below page** — clicking "Print Preview" on the recipe page adds the preview to the bottom instead of replacing the recipe content.
3. **No QR code** — the receipt has no quick way to get back to the original recipe URL.

## Fix 1: Derive line width from paper width + condensed mode

### Root cause

The `lineWidthForPaper()` method hardcodes 48 chars for 80mm and 32 chars for 58mm. These values are wrong for the default character pitch. The 48-column figure corresponds to a condensed character pitch mode that requires a physical printer DIP switch configuration — it is not the default.

### Condensed mode vs font selection

These are two independent concerns:

- **Condensed mode** is a physical printer setting (DIP switch / memory switch) that changes the character pitch, fitting more characters per line. This is a property of the printer hardware and should be stored in the Printer model.
- **Font selection** (Font A vs Font B) is a software command sent via ESC/POS at print time. It can be changed per print job and does not need to be stored on the printer.

### Correct line widths (Font A, the default)

| Paper Width | Normal | Condensed |
|-------------|--------|-----------|
| 80mm        | 42     | 48        |
| 58mm        | 30     | 36        |

### Changes

- Add a `condensed` boolean column to the `printers` table (default `false`).
- Replace `lineWidthForPaper(int $paperWidthMm)` with `lineWidth(int $paperWidthMm, bool $condensed)` that looks up the correct value from the table above.
- The web preview receives the derived line width as a prop instead of hardcoding `LINE_WIDTH = 48`.
- Update the Printer management UI to include a condensed mode toggle.

## Fix 2: Print preview replaces page content

On `Show.vue`, the recipe card grid currently always renders, with the preview appended below when `showPreview` is true.

### Changes

- Wrap the recipe card grid in `v-if="!showPreview"`.
- Move the receipt preview into the same position with `v-if="showPreview"`.
- The page header and action buttons remain visible so the user can toggle back or print.

## Fix 3: QR code at bottom of each receipt

Add a QR code linking to `source_url` at the bottom of each receipt section, just before the cut.

### Physical receipt

Call `$printer->qrCode($sourceUrl, Printer::QR_ECLEVEL_M, 5)` centered, after the closing `=` separator and before the feed + cut. The `escpos-php` library supports this natively via `Printer::qrCode()`.

### Web preview

Use a JavaScript QR code library to render an SVG/canvas QR code at the bottom of each receipt section, centered above the cut indicator.

### Condition

Only render the QR code when `recipe.source_url` is present.
