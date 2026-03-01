# Printer Management UI Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Manage print agents (displayed as "Printers") from the web UI — create, list with status, set default, test print, view job history.

**Architecture:** Single Inertia page at `/printers` with a `PrinterController`. Printer cards show status, actions, and expandable job history. "Add Printer" opens a dialog to create and display the API token. No new models or migrations needed.

**Tech Stack:** Laravel 12, Inertia.js, Vue 3, shadcn-vue (Card, Button, Dialog), Tailwind CSS 4

---

### Task 1: Install shadcn-vue Dialog component

No dialog/modal component exists yet. We need it for the "Add Printer" flow.

**Step 1: Install the Dialog component via shadcn-vue CLI**

Run: `npx shadcn-vue@latest add dialog`

This creates files in `resources/js/components/ui/dialog/`.

**Step 2: Verify the component files were created**

Run: `ls resources/js/components/ui/dialog/`

Expected: `Dialog.vue`, `DialogContent.vue`, `DialogHeader.vue`, `DialogTitle.vue`, `DialogDescription.vue`, `DialogFooter.vue`, etc.

**Step 3: Commit**

```
git add resources/js/components/ui/dialog/
git commit -m "Add shadcn-vue Dialog component"
```

---

### Task 2: Add PrinterController with index route

**Files:**
- Create: `app/Http/Controllers/PrinterController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/PrinterControllerTest.php`

**Step 1: Write the failing test**

Create `tests/Feature/PrinterControllerTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Recipe;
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

    public function test_printers_page_shows_agents(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->component('Printers/Index')
            ->has('printers', 1)
            ->where('printers.0.name', 'Kitchen Pi')
            ->where('printers.0.is_default', true)
        );
    }

    public function test_printers_page_includes_recent_jobs(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $agent->printJobs()->create([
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

    public function test_printers_page_shows_online_status(): void
    {
        PrintAgent::create([
            'name' => 'Online Pi',
            'is_default' => true,
            'last_seen_at' => now(),
        ]);
        PrintAgent::create([
            'name' => 'Offline Pi',
            'last_seen_at' => now()->subMinutes(5),
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->where('printers.0.is_online', true)
            ->where('printers.1.is_online', false)
        );
    }
}
```

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: FAIL — route not defined, controller doesn't exist.

**Step 3: Create the controller and route**

Create `app/Http/Controllers/PrinterController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use Inertia\Inertia;
use Inertia\Response;

class PrinterController extends Controller
{
    public function index(): Response
    {
        $printers = PrintAgent::with(['printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at')
                ->limit(10);
        }])->get()->map(function (PrintAgent $agent) {
            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'is_default' => $agent->is_default,
                'is_online' => $agent->last_seen_at && $agent->last_seen_at->greaterThan(now()->subMinutes(2)),
                'last_seen_at' => $agent->last_seen_at?->toISOString(),
                'recent_jobs' => $agent->printJobs->map(fn ($job) => [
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
}
```

Add route in `routes/web.php`:

```php
use App\Http\Controllers\PrinterController;

Route::get('printers', [PrinterController::class, 'index'])->name('printers.index');
```

Create a minimal placeholder page at `resources/js/Pages/Printers/Index.vue`:

```vue
<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    printers: { type: Array, required: true },
});
</script>

<template>
    <AppLayout>
        <Head title="Printers" />
        <h1 class="text-2xl font-bold">Printers</h1>
    </AppLayout>
</template>
```

**Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: PASS (4 tests)

**Step 5: Commit**

```
git add app/Http/Controllers/PrinterController.php routes/web.php resources/js/Pages/Printers/Index.vue tests/Feature/PrinterControllerTest.php
git commit -m "Add PrinterController with index route and tests"
```

---

### Task 3: Add create and delete routes

**Files:**
- Modify: `app/Http/Controllers/PrinterController.php`
- Modify: `routes/web.php`
- Modify: `tests/Feature/PrinterControllerTest.php`

**Step 1: Write the failing tests**

Add to `tests/Feature/PrinterControllerTest.php`:

```php
public function test_create_printer(): void
{
    $response = $this->post('/printers', ['name' => 'Kitchen Pi']);

    $response->assertRedirect('/printers');
    $this->assertDatabaseHas('print_agents', ['name' => 'Kitchen Pi']);
}

public function test_create_printer_returns_token(): void
{
    $response = $this->post('/printers', ['name' => 'Kitchen Pi']);

    $response->assertSessionHas('created_printer');
    $printer = session('created_printer');
    $this->assertNotEmpty($printer['api_token']);
    $this->assertNotEmpty($printer['id']);
}

public function test_first_printer_is_default(): void
{
    $this->post('/printers', ['name' => 'First']);

    $this->assertDatabaseHas('print_agents', [
        'name' => 'First',
        'is_default' => true,
    ]);
}

public function test_second_printer_is_not_default(): void
{
    PrintAgent::create(['name' => 'First', 'is_default' => true]);

    $this->post('/printers', ['name' => 'Second']);

    $this->assertDatabaseHas('print_agents', [
        'name' => 'Second',
        'is_default' => false,
    ]);
}

public function test_create_printer_requires_name(): void
{
    $response = $this->post('/printers', ['name' => '']);

    $response->assertSessionHasErrors('name');
}

public function test_delete_printer(): void
{
    $agent = PrintAgent::create(['name' => 'Kitchen Pi']);

    $response = $this->delete("/printers/{$agent->id}");

    $response->assertRedirect('/printers');
    $this->assertDatabaseMissing('print_agents', ['id' => $agent->id]);
}

public function test_cannot_delete_default_printer_if_only_one(): void
{
    $agent = PrintAgent::create(['name' => 'Only Printer', 'is_default' => true]);

    $response = $this->delete("/printers/{$agent->id}");

    $response->assertRedirect('/printers');
    $this->assertDatabaseMissing('print_agents', ['id' => $agent->id]);
}
```

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: FAIL — routes not defined.

**Step 3: Add store and destroy methods**

Add to `PrinterController`:

```php
use Illuminate\Http\Request;

public function store(Request $request)
{
    $validated = $request->validate([
        'name' => 'required|string|max:255',
    ]);

    $isDefault = PrintAgent::count() === 0;

    $agent = PrintAgent::create([
        'name' => $validated['name'],
        'is_default' => $isDefault,
    ]);

    return redirect()->route('printers.index')
        ->with('created_printer', [
            'id' => $agent->id,
            'name' => $agent->name,
            'api_token' => $agent->api_token,
        ]);
}

public function destroy(PrintAgent $printAgent)
{
    $printAgent->delete();

    return redirect()->route('printers.index')
        ->with('success', 'Printer deleted.');
}
```

Add routes in `routes/web.php`:

```php
Route::post('printers', [PrinterController::class, 'store'])->name('printers.store');
Route::delete('printers/{printAgent}', [PrinterController::class, 'destroy'])->name('printers.destroy');
```

**Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: PASS

**Step 5: Commit**

```
git add app/Http/Controllers/PrinterController.php routes/web.php tests/Feature/PrinterControllerTest.php
git commit -m "Add create and delete printer routes with tests"
```

---

### Task 4: Add set-default and test-print routes

**Files:**
- Modify: `app/Http/Controllers/PrinterController.php`
- Modify: `routes/web.php`
- Modify: `tests/Feature/PrinterControllerTest.php`

**Step 1: Write the failing tests**

Add to `tests/Feature/PrinterControllerTest.php`:

```php
use App\Events\PrintJobCreated;
use Illuminate\Support\Facades\Event;

public function test_set_default_printer(): void
{
    $first = PrintAgent::create(['name' => 'First', 'is_default' => true]);
    $second = PrintAgent::create(['name' => 'Second', 'is_default' => false]);

    $response = $this->patch("/printers/{$second->id}/default");

    $response->assertRedirect('/printers');
    $this->assertDatabaseHas('print_agents', ['id' => $second->id, 'is_default' => true]);
    $this->assertDatabaseHas('print_agents', ['id' => $first->id, 'is_default' => false]);
}

public function test_test_print_creates_job(): void
{
    Event::fake([PrintJobCreated::class]);

    $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);

    $response = $this->post("/printers/{$agent->id}/test-print");

    $response->assertRedirect('/printers');
    $this->assertDatabaseHas('print_jobs', [
        'print_agent_id' => $agent->id,
        'status' => 'pending',
        'section' => 'all',
    ]);

    Event::assertDispatched(PrintJobCreated::class);
}
```

**Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: FAIL — routes not defined.

**Step 3: Add setDefault and testPrint methods**

Add to `PrinterController`:

```php
use App\Events\PrintJobCreated;
use App\Models\Recipe;

public function setDefault(PrintAgent $printAgent)
{
    PrintAgent::where('is_default', true)->update(['is_default' => false]);
    $printAgent->update(['is_default' => true]);

    return redirect()->route('printers.index')
        ->with('success', "{$printAgent->name} is now the default printer.");
}

public function testPrint(PrintAgent $printAgent)
{
    $recipe = Recipe::create([
        'title' => 'Test Print',
        'source_url' => 'https://example.com/test',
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
        'print_agent_id' => $printAgent->id,
        'status' => 'pending',
        'section' => 'all',
        'requested_at' => now(),
    ]);

    PrintJobCreated::dispatch($printJob);

    return redirect()->route('printers.index')
        ->with('success', 'Test print job queued.');
}
```

Add routes in `routes/web.php`:

```php
Route::patch('printers/{printAgent}/default', [PrinterController::class, 'setDefault'])->name('printers.setDefault');
Route::post('printers/{printAgent}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');
```

**Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PrinterControllerTest.php`

Expected: PASS

**Step 5: Commit**

```
git add app/Http/Controllers/PrinterController.php routes/web.php tests/Feature/PrinterControllerTest.php
git commit -m "Add set-default and test-print printer routes with tests"
```

---

### Task 5: Add "Printers" nav link

**Files:**
- Modify: `resources/js/Layouts/AppLayout.vue`

**Step 1: Add the nav link**

Add a "Printers" link to the nav in `AppLayout.vue`, between "Recipes" and "Add Recipe":

```vue
<Link
    href="/printers"
    class="text-sm text-muted-foreground hover:text-foreground transition-colors"
>
    Printers
</Link>
```

**Step 2: Verify manually**

Run: `npm run dev` and `php artisan serve`

Navigate to `http://localhost:8000` and confirm "Printers" appears in the nav.

**Step 3: Commit**

```
git add resources/js/Layouts/AppLayout.vue
git commit -m "Add Printers nav link to AppLayout"
```

---

### Task 6: Build the Printers/Index.vue page

**Files:**
- Modify: `resources/js/Pages/Printers/Index.vue`

This is the main UI task. Replace the placeholder with the full page:

- "Add Printer" button that opens a Dialog
- Dialog with name input, shows token + agent ID after creation
- Printer cards with name, status badge, default badge, actions
- Expandable "Recent Jobs" section per printer
- Delete confirmation via `confirm()`

**Step 1: Build the full page**

Replace `resources/js/Pages/Printers/Index.vue` with the full implementation. Key elements:

```vue
<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
const createdPrinter = computed(() => page.props.flash?.created_printer);

// Add Printer dialog
const showAddDialog = ref(false);
const showTokenDialog = ref(false);
const tokenData = ref(null);
const form = useForm({ name: '' });

function createPrinter() {
    form.post('/printers', {
        onSuccess: () => {
            form.reset();
            showAddDialog.value = false;
            // Check if we got the created_printer flash data
            if (createdPrinter.value) {
                tokenData.value = createdPrinter.value;
                showTokenDialog.value = true;
            }
        },
    });
}

// Watch for created_printer flash data on page load (in case of redirect)
watch(createdPrinter, (val) => {
    if (val) {
        tokenData.value = val;
        showTokenDialog.value = true;
    }
}, { immediate: true });

// Expanded jobs tracking
const expandedPrinters = ref({});

function toggleJobs(printerId) {
    expandedPrinters.value[printerId] = !expandedPrinters.value[printerId];
}

// Actions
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
    if (!confirm(`Delete printer "${printer.name}"? Any pending jobs for this printer will be orphaned.`)) return;
    router.delete(`/printers/${printer.id}`);
}

// Copy to clipboard
const copied = ref(false);
function copyToken() {
    if (tokenData.value?.api_token) {
        navigator.clipboard.writeText(tokenData.value.api_token);
        copied.value = true;
        setTimeout(() => copied.value = false, 2000);
    }
}

// Status helpers
function statusColor(status) {
    switch (status) {
        case 'completed': return 'text-green-700 bg-green-50 border-green-200';
        case 'failed': return 'text-red-700 bg-red-50 border-red-200';
        case 'sent': return 'text-blue-700 bg-blue-50 border-blue-200';
        default: return 'text-yellow-700 bg-yellow-50 border-yellow-200';
    }
}
</script>
```

The template should include:
- Flash message banners (success/error)
- Header with "Printers" title and "Add Printer" button
- Empty state when no printers exist
- Grid of printer cards with:
  - Name, online/offline dot, default badge
  - Action buttons: Set Default, Test Print, Delete
  - Expandable recent jobs table
- Add Printer dialog (name input form)
- Token display dialog (shown after creation with ID, token, copy button)

**Step 2: Verify manually**

Run: `npm run dev` and `php artisan serve`

Test the full flow:
1. Navigate to `/printers` — see empty state
2. Click "Add Printer" — dialog opens
3. Enter name, submit — token dialog appears with API token
4. Close dialog — printer card appears
5. Click "Test Print" — flash message confirms job queued
6. Expand "Recent Jobs" — see the test print job
7. Add a second printer — "Set Default" button appears on non-default printers
8. Click "Set Default" — badges update
9. Click "Delete" — confirmation, printer removed

**Step 3: Commit**

```
git add resources/js/Pages/Printers/Index.vue
git commit -m "Build Printers/Index page with full management UI"
```

---

### Task 7: Run full test suite and format

**Step 1: Run Pint**

Run: `./vendor/bin/pint`

**Step 2: Run full test suite**

Run: `php artisan test`

Expected: All tests pass (59 existing + new printer tests).

**Step 3: Commit any formatting changes**

```
git add -A
git commit -m "Apply Pint formatting"
```

---

### Task 8: Push and create PR

**Step 1: Push the branch**

Run: `git push -u origin feature/agent-management`

**Step 2: Create the PR**

```
gh pr create --title "Add printer management UI" --body "$(cat <<'EOF'
## Summary
- Add `/printers` page to manage print agents from the web UI
- Create, delete, set default, and test print from the browser
- View online/offline status and recent job history per printer
- Replaces the need for `php artisan make:print-agent` for day-to-day use

## Test plan
- [ ] Navigate to `/printers` — empty state shown
- [ ] Add a printer — token dialog displays API token and agent ID
- [ ] Test print — job queued, appears in recent jobs
- [ ] Set default — default badge moves to selected printer
- [ ] Delete printer — removed with confirmation
- [ ] All existing tests still pass
EOF
)"
```
