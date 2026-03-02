# Receipt Format Improvements Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Fix receipt formatting (correct line widths, preview replaces page, QR codes at bottom of receipts)

**Architecture:** Add `font` column to Printer model to derive correct line width from font + paper width lookup table. Update ReceiptFormatterService to set the ESC/POS font and use derived widths. Restructure Show.vue so preview replaces recipe cards. Add QR codes via native ESC/POS `qrCode()` on physical receipts and a JS library for web preview.

**Tech Stack:** Laravel 12, Vue 3, mike42/escpos-php (`Printer::setFont()`, `Printer::qrCode()`), qrcode npm package

---

### Task 1: Add `font` column to printers table

**Files:**
- Create: `database/migrations/2026_03_01_120000_add_font_to_printers_table.php`
- Modify: `app/Models/Printer.php`

**Step 1: Create migration**

```bash
php artisan make:migration add_font_to_printers_table
```

Then edit the migration:

```php
public function up(): void
{
    Schema::table('printers', function (Blueprint $table) {
        $table->string('font', 1)->default('A')->after('paper_width');
    });
}

public function down(): void
{
    Schema::table('printers', function (Blueprint $table) {
        $table->dropColumn('font');
    });
}
```

**Step 2: Run migration**

```bash
php artisan migrate
```

**Step 3: Update Printer model**

In `app/Models/Printer.php`, add `'font'` to the `$fillable` array.

**Step 4: Commit**

```bash
git add -A && git commit -m "Add font column to printers table"
```

---

### Task 2: Update ReceiptFormatterService line width derivation

**Files:**
- Modify: `app/Services/ReceiptFormatterService.php`
- Modify: `tests/Unit/ReceiptFormatterServiceTest.php`

**Step 1: Write failing tests for new line width logic**

In `tests/Unit/ReceiptFormatterServiceTest.php`, replace `test_format_uses_default_line_width_of_48` and `test_format_supports_custom_line_width` with tests against the new `lineWidth()` method:

```php
public function test_line_width_returns_42_for_80mm_font_a(): void
{
    $this->assertEquals(42, ReceiptFormatterService::lineWidth(80, 'A'));
}

public function test_line_width_returns_56_for_80mm_font_b(): void
{
    $this->assertEquals(56, ReceiptFormatterService::lineWidth(80, 'B'));
}

public function test_line_width_returns_30_for_58mm_font_a(): void
{
    $this->assertEquals(30, ReceiptFormatterService::lineWidth(58, 'A'));
}

public function test_line_width_returns_40_for_58mm_font_b(): void
{
    $this->assertEquals(40, ReceiptFormatterService::lineWidth(58, 'B'));
}

public function test_format_uses_correct_default_line_width(): void
{
    $recipe = $this->makeRecipe();
    $output = $this->renderSection($recipe, 'shopping_list');

    // Default is 42 (Font A, 80mm)
    $this->assertStringContainsString(str_repeat('=', 42), $output);
    $this->assertStringNotContainsString(str_repeat('=', 48), $output);
}
```

**Step 2: Run tests to verify they fail**

```bash
php artisan test tests/Unit/ReceiptFormatterServiceTest.php
```

Expected: multiple failures since `lineWidth()` doesn't exist yet and default is still 48.

**Step 3: Implement the changes in ReceiptFormatterService**

In `app/Services/ReceiptFormatterService.php`:

1. Change the default `$lineWidth` from 48 to 42.
2. Replace `lineWidthForPaper()` with `lineWidth()`:

```php
private const LINE_WIDTHS = [
    80 => ['A' => 42, 'B' => 56],
    58 => ['A' => 30, 'B' => 40],
];

public static function lineWidth(int $paperWidthMm, string $font = 'A'): int
{
    return self::LINE_WIDTHS[$paperWidthMm][$font]
        ?? self::LINE_WIDTHS[80][$font]
        ?? 42;
}
```

3. Delete the old `lineWidthForPaper()` method.

4. Update all public method signatures — change default `$lineWidth` parameter from 48 to 42 in `printToNetwork()`, `printAll()`, `printSection()`, `formatAll()`, `formatSection()`.

5. Add a `private string $font = 'A'` property and a font-setting step. Update `formatAll()` and `formatSection()` to accept a font parameter and call `$printer->setFont()`:

```php
public function formatAll(Printer $printer, Recipe $recipe, int $lineWidth = 42, string $font = 'A'): void
{
    $this->lineWidth = $lineWidth;
    $this->font = $font;
    $printer->setFont($font === 'B' ? Printer::FONT_B : Printer::FONT_A);

    // ... rest unchanged
}
```

Apply the same pattern to `formatSection()`. Thread the `$font` parameter through `printToNetwork()`, `printAll()`, and `printSection()`.

**Step 4: Run tests to verify they pass**

```bash
php artisan test tests/Unit/ReceiptFormatterServiceTest.php
```

**Step 5: Commit**

```bash
git add -A && git commit -m "Derive line width from font and paper width"
```

---

### Task 3: Update controllers to use new line width method

**Files:**
- Modify: `app/Http/Controllers/RecipeController.php:119-153` (the `print` method)
- Modify: `app/Http/Controllers/PrinterController.php:85-149` (the `testPrint` method)

**Step 1: Update RecipeController::print()**

Replace:
```php
$lineWidth = ReceiptFormatterService::lineWidthForPaper($printer->paper_width);
$formatter->printToNetwork($recipe, $printer->ip_address, $printer->port, $lineWidth);
```

With:
```php
$lineWidth = ReceiptFormatterService::lineWidth($printer->paper_width, $printer->font);
$formatter->printToNetwork($recipe, $printer->ip_address, $printer->port, $lineWidth, $printer->font);
```

**Step 2: Update PrinterController::testPrint()**

Same replacement as above.

**Step 3: Run tests**

```bash
php artisan test
```

**Step 4: Commit**

```bash
git add -A && git commit -m "Update controllers to use font-aware line width"
```

---

### Task 4: Update Printer management UI with font selector

**Files:**
- Modify: `resources/js/Pages/Printers/Index.vue`
- Modify: `app/Http/Controllers/PrinterController.php:45-66` (the `store` method)

**Step 1: Add font to the form and validation**

In `PrinterController::store()`, add font to validation:

```php
'font' => 'nullable|string|in:A,B',
```

And to the create call:

```php
'font' => $validated['font'] ?? 'A',
```

**Step 2: Add font field to Printers/Index.vue**

Add `font: 'A'` to the `useForm` call.

In the dialog form, add a font selector next to the paper width dropdown (in the same `grid-cols-2` row, or add a third column). Use a `<select>` element:

```html
<div class="space-y-2">
    <Label for="printer-font">Font</Label>
    <select
        id="printer-font"
        v-model="form.font"
        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
    >
        <option value="A">Font A (standard)</option>
        <option value="B">Font B (compact)</option>
    </select>
</div>
```

Also display the font in the printer card info line, next to paper width:

```html
<span class="ml-2">Font {{ printer.font }}</span>
```

**Step 3: Update PrinterController::index()** to include `font` in the mapped data.

Add `'font' => $printer->font,` to the map closure.

**Step 4: Run dev server and verify the form works**

```bash
php artisan serve & npm run dev
```

**Step 5: Commit**

```bash
git add -A && git commit -m "Add font selector to printer management UI"
```

---

### Task 5: Print preview replaces page content

**Files:**
- Modify: `resources/js/Pages/Recipes/Show.vue`

**Step 1: Update Show.vue template**

Move the preview from below the grid to replace it. Change the recipe card grid:

```html
<!-- Recipe sections (hidden during preview) -->
<div v-if="!showPreview" class="grid gap-6 lg:grid-cols-3">
    <!-- ... existing cards unchanged ... -->
</div>

<!-- Receipt Preview (replaces cards) -->
<div v-else class="bg-gray-100 rounded-lg p-6">
    <ReceiptPreview :recipe="recipe" section="all" />
</div>
```

Delete the old `<!-- Receipt Preview -->` block at the bottom of the template (lines 230-236).

**Step 2: Verify in browser**

Click "Print Preview" — recipe cards should disappear, receipt preview should appear in their place. Click "Hide Preview" — cards return.

**Step 3: Commit**

```bash
git add -A && git commit -m "Print preview replaces page content instead of appending"
```

---

### Task 6: Pass line width to receipt preview and fix container sizing

**Files:**
- Modify: `resources/js/Pages/Recipes/Show.vue`
- Modify: `resources/js/components/ReceiptPreview.vue`
- Modify: `app/Http/Controllers/RecipeController.php:71-85` (the `show` method)

**Step 1: Pass line width from controller**

In `RecipeController::show()`, look up the default printer and derive the line width:

```php
public function show(Recipe $recipe): Response
{
    $printer = Printer::where('is_default', true)->first() ?? Printer::first();
    $lineWidth = $printer
        ? ReceiptFormatterService::lineWidth($printer->paper_width, $printer->font)
        : 42;

    return Inertia::render('Recipes/Show', [
        'recipe' => $recipe->only([
            'id', 'title', 'source_url', 'parsed_data',
            'shopping_list', 'mise_en_place', 'cooking_steps', 'created_at',
        ]),
        'lineWidth' => $lineWidth,
    ]);
}
```

Add the `Printer` import at the top of RecipeController if not already present (it already is).

**Step 2: Accept lineWidth prop in Show.vue**

Add `lineWidth` to defineProps:

```js
const props = defineProps({
    recipe: { type: Object, required: true },
    lineWidth: { type: Number, default: 42 },
});
```

Pass it to ReceiptPreview:

```html
<ReceiptPreview :recipe="recipe" section="all" :line-width="lineWidth" />
```

**Step 3: Update ReceiptPreview.vue to use prop**

Replace the hardcoded `const LINE_WIDTH = 48;` with a prop:

```js
const props = defineProps({
    recipe: { type: Object, required: true },
    section: { type: String, default: 'all' },
    lineWidth: { type: Number, default: 42 },
});
```

Update all references from `LINE_WIDTH` to `props.lineWidth`. The `center()`, `separator()`, and `wrapText()` functions use it — pass it in or reference the prop directly.

**Step 4: Fix container width to match line width**

Replace the hardcoded `max-w-[380px]` class with a dynamic style binding that uses `ch` units:

```html
<div
    class="receipt-preview bg-white border border-gray-300 shadow-md rounded-sm py-4 px-3 font-mono text-xs leading-relaxed mx-auto"
    :style="{ width: (props.lineWidth + 2) + 'ch' }"
>
```

The `+ 2` accounts for the `px-3` padding at this font size. Adjust as needed — the goal is that a line of exactly `lineWidth` characters fits on one line without wrapping.

**Step 5: Verify in browser**

Separator lines should no longer wrap in the preview.

**Step 6: Commit**

```bash
git add -A && git commit -m "Pass derived line width to receipt preview"
```

---

### Task 7: Add QR code to physical receipt

**Files:**
- Modify: `app/Services/ReceiptFormatterService.php`
- Modify: `tests/Unit/ReceiptFormatterServiceTest.php`

**Step 1: Write failing test**

```php
public function test_qr_code_printed_when_source_url_present(): void
{
    $recipe = $this->makeRecipe(['source_url' => 'https://example.com/recipe']);
    $output = $this->renderSection($recipe, 'shopping_list');

    // ESC/POS QR code command starts with GS ( k (1D 28 6B)
    $this->assertStringContainsString("\x1d\x28\x6b", $output);
}

public function test_no_qr_code_when_source_url_missing(): void
{
    $recipe = $this->makeRecipe(['source_url' => null]);
    $output = $this->renderSection($recipe, 'shopping_list');

    $this->assertStringNotContainsString("\x1d\x28\x6b", $output);
}
```

**Step 2: Run tests to verify they fail**

```bash
php artisan test tests/Unit/ReceiptFormatterServiceTest.php --filter="qr_code"
```

**Step 3: Implement QR code printing**

Add a `printQrCode` method and call it at the end of each render method:

```php
private function printQrCode(Printer $printer, ?string $url): void
{
    if (empty($url)) {
        return;
    }

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->qrCode($url, Printer::QR_ECLEVEL_M, 5);
    $printer->setJustification(Printer::JUSTIFY_LEFT);
    $printer->feed(1);
}
```

In each render method (`renderShoppingList`, `renderMiseEnPlace`, `renderCookingSteps`), call `$this->printQrCode($printer, $recipe->source_url);` after the closing `=` separator and `feed(2)`, right before the method returns. The `source_url` needs to be threaded through — currently `renderMiseEnPlace` and `renderCookingSteps` don't receive it. The simplest fix: all three render methods already receive the `$recipe` object, so just access `$recipe->source_url` directly.

**Step 4: Run tests**

```bash
php artisan test tests/Unit/ReceiptFormatterServiceTest.php
```

**Step 5: Commit**

```bash
git add -A && git commit -m "Add QR code to bottom of each printed receipt section"
```

---

### Task 8: Add QR code to web preview

**Files:**
- Modify: `resources/js/components/ReceiptPreview.vue`
- `package.json` (npm install)

**Step 1: Install qrcode library**

```bash
npm install qrcode
```

**Step 2: Add QR code component to ReceiptPreview.vue**

Import the library and create a QR code rendering function:

```js
import { ref, onMounted, watch } from 'vue';
import QRCode from 'qrcode';

// Generate QR code data URL
const qrDataUrl = ref('');

async function generateQr() {
    if (props.recipe.source_url) {
        qrDataUrl.value = await QRCode.toDataURL(props.recipe.source_url, {
            width: 120,
            margin: 1,
            color: { dark: '#000000', light: '#ffffff' },
        });
    }
}

onMounted(generateQr);
watch(() => props.recipe.source_url, generateQr);
```

**Step 3: Add QR code to template**

In each receipt section, add the QR code after the closing `=` separator and before the cut indicator:

```html
<div v-if="qrDataUrl" class="flex justify-center my-2">
    <img :src="qrDataUrl" alt="Recipe QR code" class="w-[120px] h-[120px]" />
</div>
```

Place this block in all three sections (shopping list, mise en place, cooking steps) — right after the closing `{{ separator('=') }}` div and before the cut indicator div.

**Step 4: Verify in browser**

QR codes should appear centered at the bottom of each receipt section in the preview.

**Step 5: Commit**

```bash
git add -A && git commit -m "Add QR code to receipt web preview"
```

---

### Task 9: Final cleanup and format

**Step 1: Run Pint**

```bash
./vendor/bin/pint
```

**Step 2: Run full test suite**

```bash
php artisan test
```

**Step 3: Build frontend**

```bash
npm run build
```

**Step 4: Commit any formatting changes**

```bash
git add -A && git commit -m "Format with Pint"
```
