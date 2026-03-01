# Self-Hosted Architecture Refactor — Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Consolidate the two-part system (cloud app + print agent) into a single self-hosted Laravel app that prints directly to network printers.

**Architecture:** The app runs on a local server (Raspberry Pi, Linux, Mac) on the same network as the printer(s). It connects directly to printers via TCP using `mike42/escpos-php`. A Cloudflare tunnel can optionally expose the app to the internet. The Node.js print agent and all WebSocket/broadcasting infrastructure are removed.

**Tech Stack:** Laravel 12, Inertia.js/Vue 3, SQLite, `mike42/escpos-php`, Tailwind CSS 4, shadcn-vue

**Design Doc:** `docs/plans/2026-03-01-self-hosted-refactor-design.md`

---

## Task 1: Create Migration — Rename `print_agents` to `printers`

A single migration that transforms the database schema: renames the table, adds printer connection columns, drops agent-specific columns, and updates the foreign key in `print_jobs`.

**Files:**
- Create: `database/migrations/2026_03_01_060000_refactor_print_agents_to_printers.php`

**Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_agents', function (Blueprint $table) {
            $table->string('ip_address')->after('name')->default('');
            $table->unsignedInteger('port')->after('ip_address')->default(9100);
            $table->unsignedInteger('paper_width')->after('port')->default(80);

            $table->dropColumn(['api_token', 'status', 'last_seen_at']);
        });

        Schema::rename('print_agents', 'printers');

        // Update foreign key: rename column from print_agent_id to printer_id
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->renameColumn('print_agent_id', 'printer_id');
        });
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->renameColumn('printer_id', 'print_agent_id');
        });

        Schema::rename('printers', 'print_agents');

        Schema::table('print_agents', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'port', 'paper_width']);

            $table->string('api_token', 64)->unique()->after('name')->default('');
            $table->string('status')->default('offline')->after('api_token');
            $table->timestamp('last_seen_at')->nullable()->after('is_default');
        });
    }
};
```

**Step 2: Run the migration**

Run: `php artisan migrate`
Expected: Migration runs successfully.

**Step 3: Commit**

```
git add database/migrations/2026_03_01_060000_refactor_print_agents_to_printers.php
git commit -m "Add migration to refactor print_agents to printers table"
```

---

## Task 2: Create `Printer` Model (Replace `PrintAgent`)

**Files:**
- Create: `app/Models/Printer.php`
- Modify: `app/Models/PrintJob.php`

**Step 1: Write test for Printer model**

There's no unit test needed for the model itself — it will be exercised through the controller tests in later tasks. The key validation is that the migration and model work together.

**Step 2: Create the Printer model**

Create `app/Models/Printer.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'ip_address',
        'port',
        'paper_width',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'paper_width' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
```

**Step 3: Update PrintJob model**

In `app/Models/PrintJob.php`, change the `printAgent` relationship to `printer`:

- Replace `'print_agent_id'` in `$fillable` with `'printer_id'`
- Rename `printAgent()` method to `printer()`, returning `$this->belongsTo(Printer::class)`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    protected $fillable = [
        'recipe_id',
        'printer_id',
        'status',
        'section',
        'requested_at',
        'completed_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
```

**Step 4: Run migrate:fresh to verify everything works together**

Run: `php artisan migrate:fresh`
Expected: All migrations run without error.

**Step 5: Commit**

```
git add app/Models/Printer.php app/Models/PrintJob.php
git commit -m "Add Printer model and update PrintJob relationship"
```

---

## Task 3: Update `ReceiptFormatterService` for Dynamic Line Width

The service currently uses a hardcoded `LINE_WIDTH = 48`. It needs to accept the line width as a parameter so different paper widths are supported (80mm = 48 chars, 58mm = 32 chars).

**Files:**
- Modify: `app/Services/ReceiptFormatterService.php`
- Modify: `tests/Unit/ReceiptFormatterServiceTest.php`

**Step 1: Write failing tests for dynamic line width**

Add tests to `tests/Unit/ReceiptFormatterServiceTest.php`:

```php
public function test_format_uses_default_line_width_of_48(): void
{
    $recipe = $this->makeRecipe();
    $output = $this->renderSection($recipe, 'shopping_list');

    // Separator line should be 48 characters of '='
    $this->assertStringContainsString(str_repeat('=', 48), $output);
}

public function test_format_supports_custom_line_width(): void
{
    $recipe = $this->makeRecipe();
    $output = $this->renderSectionWithWidth($recipe, 'shopping_list', 32);

    // Separator line should be 32 characters of '='
    $this->assertStringContainsString(str_repeat('=', 32), $output);
    $this->assertStringNotContainsString(str_repeat('=', 48), $output);
}
```

Add the helper method:

```php
private function renderSectionWithWidth(Recipe $recipe, string $section, int $lineWidth): string
{
    $connector = new DummyPrintConnector;
    $printer = new Printer($connector);

    $this->formatter->formatSection($printer, $recipe, $section, $lineWidth);

    $output = $connector->getData();
    $printer->close();

    return $output;
}
```

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Unit/ReceiptFormatterServiceTest.php --filter="custom_line_width"`
Expected: FAIL — `formatSection` doesn't accept a line width parameter yet.

**Step 3: Implement dynamic line width**

In `app/Services/ReceiptFormatterService.php`:

1. Change `LINE_WIDTH` from a constant to an instance property with a default of 48.
2. Add an optional `int $lineWidth` parameter to `printAll`, `printSection`, `formatAll`, and `formatSection`. When provided, set `$this->lineWidth` before formatting.
3. Replace all `self::LINE_WIDTH` references with `$this->lineWidth`.
4. Add a static helper `lineWidthForPaper(int $paperWidthMm): int` that maps 80→48, 58→32.

```php
private int $lineWidth = 48;

public static function lineWidthForPaper(int $paperWidthMm): int
{
    return match ($paperWidthMm) {
        58 => 32,
        default => 48,
    };
}

public function formatAll(Printer $printer, Recipe $recipe, int $lineWidth = 48): void
{
    $this->lineWidth = $lineWidth;
    // ... rest unchanged, but uses $this->lineWidth instead of self::LINE_WIDTH
}

public function formatSection(Printer $printer, Recipe $recipe, string $section, int $lineWidth = 48): void
{
    $this->lineWidth = $lineWidth;
    // ... rest unchanged
}
```

Update `printAll` and `printSection` to also accept and pass through `$lineWidth`:

```php
public function printAll(Recipe $recipe, PrintConnector $connector, int $lineWidth = 48): void
{
    $printer = new Printer($connector);
    try {
        $this->formatAll($printer, $recipe, $lineWidth);
    } finally {
        $printer->close();
    }
}

public function printSection(Recipe $recipe, string $section, PrintConnector $connector, int $lineWidth = 48): void
{
    $printer = new Printer($connector);
    try {
        $this->formatSection($printer, $recipe, $section, $lineWidth);
    } finally {
        $printer->close();
    }
}
```

Replace all `self::LINE_WIDTH` with `$this->lineWidth` throughout the private methods (`printHeader`, `printSectionTitle`, `printSeparator`, `printWrapped`).

**Step 4: Run all formatter tests**

Run: `php artisan test tests/Unit/ReceiptFormatterServiceTest.php`
Expected: All tests PASS.

**Step 5: Commit**

```
git add app/Services/ReceiptFormatterService.php tests/Unit/ReceiptFormatterServiceTest.php
git commit -m "Support dynamic line width in ReceiptFormatterService"
```

---

## Task 4: Update `PrinterController` for Direct Printing

Replace the event-based flow with direct ESC/POS printing. The controller now creates a `NetworkPrintConnector` and calls `ReceiptFormatterService` directly.

**Files:**
- Modify: `app/Http/Controllers/PrinterController.php`
- Modify: `tests/Feature/PrinterControllerTest.php`

**Step 1: Rewrite tests for the new controller**

Replace `tests/Feature/PrinterControllerTest.php` entirely. Key changes:
- All `PrintAgent` references → `Printer`
- `'print_agents'` table → `'printers'`
- `store()` tests: validate `ip_address` and `port` fields, no API token
- Remove online/offline status tests
- Test print: mock `ReceiptFormatterService` instead of asserting event dispatch
- Test print failure: mock a connection error

```php
<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\Recipe;
use App\Services\ReceiptFormatterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrinterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_printers_page_loads(): void
    {
        $response = $this->get('/printers');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Printers/Index'));
    }

    public function test_printers_page_shows_printers(): void
    {
        Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
            'is_default' => true,
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->component('Printers/Index')
            ->has('printers', 1)
            ->where('printers.0.name', 'Kitchen Printer')
            ->where('printers.0.ip_address', '192.168.1.50')
            ->where('printers.0.port', 9100)
            ->where('printers.0.is_default', true)
        );
    }

    public function test_printers_page_includes_recent_jobs(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $printer->printJobs()->create([
            'recipe_id' => $recipe->id,
            'status' => 'completed',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->has('printers.0.recent_jobs', 1)
            ->where('printers.0.recent_jobs.0.recipe_title', 'Test Recipe')
        );
    }

    public function test_create_printer(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
        ]);

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
        ]);
    }

    public function test_first_printer_is_default(): void
    {
        $this->post('/printers', [
            'name' => 'First',
            'ip_address' => '192.168.1.50',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'First',
            'is_default' => true,
        ]);
    }

    public function test_second_printer_is_not_default(): void
    {
        Printer::create([
            'name' => 'First',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $this->post('/printers', [
            'name' => 'Second',
            'ip_address' => '192.168.1.51',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'Second',
            'is_default' => false,
        ]);
    }

    public function test_create_printer_requires_name(): void
    {
        $response = $this->post('/printers', [
            'name' => '',
            'ip_address' => '192.168.1.50',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_create_printer_requires_ip_address(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '',
        ]);

        $response->assertSessionHasErrors('ip_address');
    }

    public function test_create_printer_validates_port_is_numeric(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 'abc',
        ]);

        $response->assertSessionHasErrors('port');
    }

    public function test_create_printer_defaults_port_to_9100(): void
    {
        $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'Kitchen Printer',
            'port' => 9100,
        ]);
    }

    public function test_create_printer_validates_paper_width(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'paper_width' => 60,
        ]);

        $response->assertSessionHasErrors('paper_width');
    }

    public function test_delete_printer(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
        ]);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_can_delete_default_printer_even_if_only_one(): void
    {
        $printer = Printer::create([
            'name' => 'Only Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_set_default_printer(): void
    {
        $first = Printer::create(['name' => 'First', 'ip_address' => '192.168.1.50', 'is_default' => true]);
        $second = Printer::create(['name' => 'Second', 'ip_address' => '192.168.1.51', 'is_default' => false]);

        $response = $this->patch("/printers/{$second->id}/default");

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', ['id' => $second->id, 'is_default' => true]);
        $this->assertDatabaseHas('printers', ['id' => $first->id, 'is_default' => false]);
    }

    public function test_test_print_creates_job_and_prints(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printAll')->once();
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('print_jobs', [
            'printer_id' => $printer->id,
            'status' => 'completed',
            'section' => 'all',
        ]);
    }

    public function test_test_print_cleans_up_recipe_on_success(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printAll')->once();
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $this->post("/printers/{$printer->id}/test-print");

        $this->assertDatabaseMissing('recipes', [
            'source_url' => 'mise-en-place://test-print',
        ]);
    }

    public function test_test_print_records_failure(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printAll')
                ->once()
                ->andThrow(new \Exception('Connection refused'));
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('print_jobs', [
            'printer_id' => $printer->id,
            'status' => 'failed',
        ]);
    }
}
```

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`
Expected: FAIL — controller still references PrintAgent and old schema.

**Step 3: Rewrite PrinterController**

Replace `app/Http/Controllers/PrinterController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Printer;
use App\Models\Recipe;
use App\Services\ReceiptFormatterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

class PrinterController extends Controller
{
    public function index(): Response
    {
        $printers = Printer::with(['printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at');
        }])->get()->map(function (Printer $printer) {
            return [
                'id' => $printer->id,
                'name' => $printer->name,
                'ip_address' => $printer->ip_address,
                'port' => $printer->port,
                'paper_width' => $printer->paper_width,
                'is_default' => $printer->is_default,
                'recent_jobs' => $printer->printJobs->take(10)->map(fn ($job) => [
                    'id' => $job->id,
                    'recipe_title' => $job->recipe?->title ?? 'Unknown',
                    'status' => $job->status,
                    'section' => $job->section,
                    'requested_at' => $job->requested_at?->toISOString(),
                    'completed_at' => $job->completed_at?->toISOString(),
                    'error_message' => $job->error_message,
                ]),
            ];
        });

        return Inertia::render('Printers/Index', [
            'printers' => $printers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ip_address' => 'required|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'paper_width' => 'nullable|integer|in:58,80',
        ]);

        $isDefault = Printer::count() === 0;

        Printer::create([
            'name' => $validated['name'],
            'ip_address' => $validated['ip_address'],
            'port' => $validated['port'] ?? 9100,
            'paper_width' => $validated['paper_width'] ?? 80,
            'is_default' => $isDefault,
        ]);

        return redirect()->route('printers.index')
            ->with('success', 'Printer added.');
    }

    public function destroy(Printer $printer): RedirectResponse
    {
        $printer->delete();

        return redirect()->route('printers.index')
            ->with('success', 'Printer deleted.');
    }

    public function setDefault(Printer $printer): RedirectResponse
    {
        Printer::where('is_default', true)->update(['is_default' => false]);
        $printer->update(['is_default' => true]);

        return redirect()->route('printers.index')
            ->with('success', "{$printer->name} is now the default printer.");
    }

    public function testPrint(Printer $printer, ReceiptFormatterService $formatter): RedirectResponse
    {
        $recipe = Recipe::create([
            'title' => 'Test Print',
            'source_url' => 'mise-en-place://test-print',
            'shopping_list' => [
                'produce' => [
                    ['item' => 'Lemons', 'quantity' => '2'],
                    ['item' => 'Fresh basil', 'quantity' => '1 bunch'],
                ],
                'pantry' => [
                    ['item' => 'Olive oil', 'quantity' => '2 tbsp'],
                    ['item' => 'Salt', 'quantity' => 'to taste'],
                ],
            ],
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Prep ingredients',
                    'dry' => [
                        ['ingredient' => 'Salt', 'quantity' => '1 tsp', 'prep' => ''],
                    ],
                    'wet' => [
                        ['ingredient' => 'Olive oil', 'quantity' => '2 tbsp', 'prep' => ''],
                        ['ingredient' => 'Lemon juice', 'quantity' => '1 tbsp', 'prep' => 'freshly squeezed'],
                    ],
                ],
            ],
            'cooking_steps' => [
                ['step' => 1, 'instruction' => 'This is a test print. If you can read this, your printer is working correctly.'],
            ],
        ]);

        $printJob = $recipe->printJobs()->create([
            'printer_id' => $printer->id,
            'status' => 'failed',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        try {
            $lineWidth = ReceiptFormatterService::lineWidthForPaper($printer->paper_width);
            $connector = new NetworkPrintConnector($printer->ip_address, $printer->port);
            $formatter->printAll($recipe, $connector, $lineWidth);

            $printJob->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $recipe->delete();

            return redirect()->route('printers.index')
                ->with('success', 'Test print sent successfully.');
        } catch (\Exception $e) {
            $printJob->update([
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            $recipe->delete();

            return redirect()->route('printers.index')
                ->with('error', "Print failed: {$e->getMessage()}");
        }
    }
}
```

**Step 4: Update routes**

In `routes/web.php`, change route model binding from `{printAgent}` to `{printer}`:

```php
Route::get('printers', [PrinterController::class, 'index'])->name('printers.index');
Route::post('printers', [PrinterController::class, 'store'])->name('printers.store');
Route::delete('printers/{printer}', [PrinterController::class, 'destroy'])->name('printers.destroy');
Route::patch('printers/{printer}/default', [PrinterController::class, 'setDefault'])->name('printers.setDefault');
Route::post('printers/{printer}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');
```

**Step 5: Run tests**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`
Expected: All tests PASS.

**Step 6: Commit**

```
git add app/Http/Controllers/PrinterController.php tests/Feature/PrinterControllerTest.php routes/web.php
git commit -m "Rewrite PrinterController for direct network printing"
```

---

## Task 5: Update `RecipeController::print()` for Direct Printing

**Files:**
- Modify: `app/Http/Controllers/RecipeController.php`
- Modify: `tests/Feature/RecipeControllerTest.php`

**Step 1: Update tests**

In `tests/Feature/RecipeControllerTest.php`, update the print-related tests:

Replace the existing `test_print_creates_pending_print_job` and `test_print_fails_without_agent` tests:

```php
public function test_print_sends_to_default_printer(): void
{
    $this->mock(ReceiptFormatterService::class, function ($mock) {
        $mock->shouldReceive('lineWidthForPaper')->andReturn(48);
        $mock->shouldReceive('printAll')->once();
    });

    $printer = Printer::create([
        'name' => 'Test Printer',
        'ip_address' => '192.168.1.50',
        'is_default' => true,
    ]);
    $recipe = Recipe::create([
        'title' => 'Print Me',
        'source_url' => 'https://example.com',
    ]);

    $response = $this->post("/recipes/{$recipe->id}/print");

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $this->assertDatabaseHas('print_jobs', [
        'recipe_id' => $recipe->id,
        'printer_id' => $printer->id,
        'status' => 'completed',
        'section' => 'all',
    ]);
}

public function test_print_fails_without_printer(): void
{
    $recipe = Recipe::create([
        'title' => 'No Printer',
        'source_url' => 'https://example.com',
    ]);

    $response = $this->post("/recipes/{$recipe->id}/print");

    $response->assertRedirect();
    $response->assertSessionHas('error');
}

public function test_print_records_failure_on_error(): void
{
    $this->mock(ReceiptFormatterService::class, function ($mock) {
        $mock->shouldReceive('lineWidthForPaper')->andReturn(48);
        $mock->shouldReceive('printAll')
            ->once()
            ->andThrow(new \Exception('Connection refused'));
    });

    Printer::create([
        'name' => 'Test Printer',
        'ip_address' => '192.168.1.50',
        'is_default' => true,
    ]);
    $recipe = Recipe::create([
        'title' => 'Print Me',
        'source_url' => 'https://example.com',
    ]);

    $response = $this->post("/recipes/{$recipe->id}/print");

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('print_jobs', [
        'recipe_id' => $recipe->id,
        'status' => 'failed',
    ]);
}
```

Update the import at the top: replace `use App\Models\PrintAgent;` with `use App\Models\Printer;` and add `use App\Services\ReceiptFormatterService;`.

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/RecipeControllerTest.php --filter="print"`
Expected: FAIL — controller still uses old flow.

**Step 3: Rewrite RecipeController::print()**

In `app/Http/Controllers/RecipeController.php`:

- Replace `use App\Events\PrintJobCreated;` and `use App\Models\PrintAgent;` with `use App\Models\Printer;`, `use App\Services\ReceiptFormatterService;`, and `use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;`
- Rewrite the `print()` method:

```php
public function print(Recipe $recipe, ReceiptFormatterService $formatter)
{
    $printer = Printer::where('is_default', true)->first()
        ?? Printer::first();

    if (! $printer) {
        return back()->with('error', 'No printer configured. Add one in Printer settings.');
    }

    $printJob = $recipe->printJobs()->create([
        'printer_id' => $printer->id,
        'status' => 'failed',
        'section' => 'all',
        'requested_at' => now(),
    ]);

    try {
        $lineWidth = ReceiptFormatterService::lineWidthForPaper($printer->paper_width);
        $connector = new NetworkPrintConnector($printer->ip_address, $printer->port);
        $formatter->printAll($recipe, $connector, $lineWidth);

        $printJob->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        return back()->with('success', 'Printed successfully.');
    } catch (\Exception $e) {
        $printJob->update([
            'error_message' => $e->getMessage(),
            'completed_at' => now(),
        ]);

        return back()->with('error', "Print failed: {$e->getMessage()}");
    }
}
```

**Step 4: Run all RecipeController tests**

Run: `php artisan test tests/Feature/RecipeControllerTest.php`
Expected: All tests PASS.

**Step 5: Commit**

```
git add app/Http/Controllers/RecipeController.php tests/Feature/RecipeControllerTest.php
git commit -m "Update RecipeController to print directly to network printer"
```

---

## Task 6: Update Frontend — Printers/Index.vue

**Files:**
- Modify: `resources/js/Pages/Printers/Index.vue`

**Step 1: Rewrite the page**

Key changes:
- Add Printer dialog: fields for name, IP address, port (default 9100), paper width (default 80)
- Remove token display dialog entirely
- Remove online/offline status dot
- Show IP:port on printer cards
- Show paper width on printer cards
- Remove "Never connected" / "Last seen" text
- Remove token copy functionality

```vue
<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog, DialogContent, DialogDescription, DialogFooter,
    DialogHeader, DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps({
    printers: { type: Array, required: true },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

// Add Printer dialog
const showAddDialog = ref(false);
const form = useForm({
    name: '',
    ip_address: '',
    port: 9100,
    paper_width: 80,
});

function createPrinter() {
    form.post('/printers', {
        onSuccess: () => {
            form.reset();
            showAddDialog.value = false;
        },
    });
}

// Expanded jobs tracking
const expandedPrinters = ref({});

function toggleJobs(printerId) {
    expandedPrinters.value[printerId] = !expandedPrinters.value[printerId];
}

// Actions with loading states
const settingDefault = ref(null);
const testingPrint = ref(null);

function setDefault(printer) {
    settingDefault.value = printer.id;
    router.patch(`/printers/${printer.id}/default`, {}, {
        onFinish: () => settingDefault.value = null,
    });
}

function testPrint(printer) {
    testingPrint.value = printer.id;
    router.post(`/printers/${printer.id}/test-print`, {}, {
        onFinish: () => testingPrint.value = null,
    });
}

function deletePrinter(printer) {
    if (!confirm(`Delete printer "${printer.name}"?`)) return;
    router.delete(`/printers/${printer.id}`);
}

// Status badge helpers
function statusColor(status) {
    switch (status) {
        case 'completed': return 'text-green-700 bg-green-50 border-green-200';
        case 'failed': return 'text-red-700 bg-red-50 border-red-200';
        default: return 'text-yellow-700 bg-yellow-50 border-yellow-200';
    }
}
</script>

<template>
    <AppLayout>
        <Head title="Printers" />

        <!-- Flash messages -->
        <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
            <p class="text-sm text-green-800">{{ flashSuccess }}</p>
        </div>

        <div v-if="flashError" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3">
            <p class="text-sm text-red-800">{{ flashError }}</p>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold">Printers</h1>
            <Button @click="showAddDialog = true">Add Printer</Button>
        </div>

        <!-- Empty state -->
        <div v-if="printers.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No printers configured yet.</p>
            <Button variant="link" class="mt-2" @click="showAddDialog = true">
                Add your first printer
            </Button>
        </div>

        <!-- Printer cards -->
        <div v-else class="grid gap-4">
            <Card v-for="printer in printers" :key="printer.id">
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <CardTitle class="text-base">{{ printer.name }}</CardTitle>
                            <span
                                v-if="printer.is_default"
                                class="text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-full px-2 py-0.5"
                            >
                                Default
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                v-if="!printer.is_default"
                                variant="outline"
                                size="sm"
                                :disabled="settingDefault === printer.id"
                                @click="setDefault(printer)"
                            >
                                {{ settingDefault === printer.id ? 'Setting...' : 'Set Default' }}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="testingPrint === printer.id"
                                @click="testPrint(printer)"
                            >
                                {{ testingPrint === printer.id ? 'Printing...' : 'Test Print' }}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="text-red-600 hover:text-red-700 hover:bg-red-50"
                                @click="deletePrinter(printer)"
                            >
                                Delete
                            </Button>
                        </div>
                    </div>
                </CardHeader>
                <CardContent>
                    <p class="text-sm text-muted-foreground mb-3">
                        {{ printer.ip_address }}:{{ printer.port }}
                        <span class="ml-2">{{ printer.paper_width }}mm paper</span>
                    </p>

                    <!-- Recent Jobs toggle -->
                    <div v-if="printer.recent_jobs && printer.recent_jobs.length > 0">
                        <button
                            class="text-sm text-muted-foreground hover:text-foreground flex items-center gap-1"
                            @click="toggleJobs(printer.id)"
                        >
                            <span class="text-xs">{{ expandedPrinters[printer.id] ? '&#9660;' : '&#9654;' }}</span>
                            Recent Jobs ({{ printer.recent_jobs.length }})
                        </button>

                        <div v-if="expandedPrinters[printer.id]" class="mt-2 space-y-2">
                            <div
                                v-for="job in printer.recent_jobs"
                                :key="job.id"
                                class="flex items-center justify-between text-sm border rounded-md p-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span>{{ job.recipe_title || 'Untitled' }}</span>
                                    <span
                                        class="text-xs font-medium border rounded-full px-2 py-0.5"
                                        :class="statusColor(job.status)"
                                    >
                                        {{ job.status }}
                                    </span>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ new Date(job.requested_at).toLocaleString() }}
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No recent jobs
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Add Printer Dialog -->
        <Dialog v-model:open="showAddDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add Printer</DialogTitle>
                    <DialogDescription>
                        Connect to a thermal printer on your local network.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="createPrinter">
                    <div class="space-y-4 py-4">
                        <div class="space-y-2">
                            <Label for="printer-name">Name</Label>
                            <Input
                                id="printer-name"
                                v-model="form.name"
                                placeholder="e.g. Kitchen Printer"
                                :class="{ 'border-red-500': form.errors.name }"
                            />
                            <p v-if="form.errors.name" class="text-sm text-red-600">
                                {{ form.errors.name }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="printer-ip">IP Address</Label>
                            <Input
                                id="printer-ip"
                                v-model="form.ip_address"
                                placeholder="e.g. 192.168.1.50"
                                :class="{ 'border-red-500': form.errors.ip_address }"
                            />
                            <p v-if="form.errors.ip_address" class="text-sm text-red-600">
                                {{ form.errors.ip_address }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <Label for="printer-port">Port</Label>
                                <Input
                                    id="printer-port"
                                    v-model.number="form.port"
                                    type="number"
                                    :class="{ 'border-red-500': form.errors.port }"
                                />
                                <p v-if="form.errors.port" class="text-sm text-red-600">
                                    {{ form.errors.port }}
                                </p>
                            </div>

                            <div class="space-y-2">
                                <Label for="printer-paper">Paper Width</Label>
                                <select
                                    id="printer-paper"
                                    v-model.number="form.paper_width"
                                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <option :value="80">80mm (standard)</option>
                                    <option :value="58">58mm (narrow)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showAddDialog = false">
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Adding...' : 'Add Printer' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
```

**Step 2: Update Recipes/Show.vue print button text**

In `resources/js/Pages/Recipes/Show.vue` line 106, change `'Queuing...'` to `'Printing...'`:

```
{{ printing ? 'Printing...' : 'Print' }}
```

**Step 3: Verify dev server renders correctly**

Run: `npm run build` (or check with `npm run dev` manually)
Expected: Build succeeds with no errors.

**Step 4: Commit**

```
git add resources/js/Pages/Printers/Index.vue resources/js/Pages/Recipes/Show.vue
git commit -m "Update Printers UI for direct network printing"
```

---

## Task 7: Delete Agent Infrastructure

Remove all files related to the remote print agent architecture.

**Files to delete:**
- `print-agent/` (entire directory)
- `app/Events/PrintJobCreated.php`
- `app/Http/Middleware/AuthenticatePrintAgent.php`
- `app/Http/Controllers/PrintAgentApiController.php`
- `app/Console/Commands/MakePrintAgent.php`
- `app/Models/PrintAgent.php`
- `tests/Feature/PrintAgentApiTest.php`
- `routes/channels.php`
- `config/reverb.php`

**Files to modify:**
- `routes/api.php` — empty or delete if no other API routes
- `bootstrap/app.php` — remove `channels` and `api` routing if emptied

**Step 1: Delete the files**

```bash
rm -rf print-agent/
rm app/Events/PrintJobCreated.php
rm app/Http/Middleware/AuthenticatePrintAgent.php
rm app/Http/Controllers/PrintAgentApiController.php
rm app/Console/Commands/MakePrintAgent.php
rm app/Models/PrintAgent.php
rm tests/Feature/PrintAgentApiTest.php
rm routes/channels.php
rm config/reverb.php
```

**Step 2: Clean up routes/api.php**

Replace contents with an empty route file:

```php
<?php

use Illuminate\Support\Facades\Route;
```

**Step 3: Update bootstrap/app.php**

Remove the `channels` line and the `api` line from `withRouting`:

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
```

**Step 4: Remove laravel/reverb from composer**

```bash
composer remove laravel/reverb
```

Check if `pusher/pusher-php-server` is still a dependency. If so and nothing else uses it:

```bash
composer remove pusher/pusher-php-server
```

**Step 5: Run all tests**

Run: `php artisan test`
Expected: All tests PASS. No references to deleted files remain.

**Step 6: Commit**

```
git add -A
git commit -m "Remove print agent infrastructure and broadcasting"
```

---

## Task 8: Add Health Check Endpoint

**Files:**
- Modify: `bootstrap/app.php` (already has `/up`, may just need verification)

**Step 1: Verify the health check**

Laravel already has a built-in health check at `/up` configured in `bootstrap/app.php` (`health: '/up'`). Verify it works:

Run: `php artisan serve` (in one terminal), then `curl http://localhost:8000/up`
Expected: 200 OK response.

This is sufficient. No additional health endpoint needed — Cloudflare tunnel can use `/up`.

**Step 2: Commit (if any changes)**

No changes expected for this task. Move on.

---

## Task 9: Update Documentation

**Files:**
- Modify: `CLAUDE.md`
- Modify: `docs/plans/project-plan.md`
- Create: `docs/deployment.md`

**Step 1: Update CLAUDE.md**

Key changes to `CLAUDE.md`:
- **Project Overview:** Change "cloud-hosted" to "self-hosted". Remove "Raspberry Pi print agent on the local network" — the app itself runs locally.
- **Architecture section:** Replace the two-part system with the single-app description. Remove Print Agent subsection. Remove WebSocket/Reverb references.
- **Backend Structure:** Remove Events, PrintAgentApiController, AuthenticatePrintAgent middleware. Add Printer model, update services description.
- **Key Domain Models:** Replace PrintAgent with Printer (with ip_address, port, paper_width). Update PrintJob (printer_id, simplified status).
- **Recipe Data Flow:** Remove WebSocket/event dispatch step. Show direct printing.
- **Print Job State Machine:** Simplify to just completed/failed.
- **Environment Variables:** Remove any broadcasting/Reverb variables.
- **Print System Notes:** Update to reflect direct printing (no agent).

**Step 2: Update project-plan.md**

- Update "Decisions Made" section: remove agent-related decisions, add self-hosted architecture decision
- Update Architecture Overview diagram: single box, no WebSocket
- Mark the refactor as a new phase or update Phase 6 notes
- Update Print Job State Machine

**Step 3: Create docs/deployment.md**

Write a deployment guide covering:
- Prerequisites (PHP 8.2+, SQLite, Composer, Node.js for frontend build)
- Laravel app setup on Raspberry Pi or local server
- Printer network configuration
- Cloudflare tunnel setup (optional section)
- Systemd service for Laravel

**Step 4: Commit**

```
git add CLAUDE.md docs/plans/project-plan.md docs/deployment.md
git commit -m "Update documentation for self-hosted architecture"
```

---

## Task 10: Run Full Test Suite and Verify

**Step 1: Fresh migration test**

```bash
php artisan migrate:fresh
```
Expected: All migrations run cleanly.

**Step 2: Run full test suite**

```bash
php artisan test
```
Expected: All tests pass, no references to old agent infrastructure.

**Step 3: Run Pint for code formatting**

```bash
./vendor/bin/pint
```
Expected: All files formatted per PSR-12.

**Step 4: Build frontend**

```bash
npm run build
```
Expected: Build succeeds with no errors.

**Step 5: Search for stale references**

Search the codebase for any remaining references to the old architecture:

```bash
grep -r "PrintAgent" app/ tests/ routes/ resources/ config/ --include="*.php" --include="*.vue" --include="*.js"
grep -r "print_agent" app/ tests/ routes/ resources/ config/ database/ --include="*.php" --include="*.vue" --include="*.js"
grep -r "Reverb\|reverb" app/ config/ --include="*.php"
grep -r "PrintJobCreated" app/ tests/ --include="*.php"
```
Expected: No matches for any of these.

**Step 6: Final commit if any Pint changes**

```bash
git add -A
git commit -m "Format code with Pint"
```
