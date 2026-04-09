# Receipt Tape Home Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign the home page from a marketing landing page to a functional receipt-styled dashboard with cool steel palette and monospace typography.

**Architecture:** Frontend-only visual changes (palette, fonts, layout) plus a small backend change to pass recipe/printer counts to the home page. All shadcn-vue tokens shift from warm hue 80 to cool hue 260. The home page is rewritten as a centered receipt element.

**Tech Stack:** Vue 3 (Composition API), Tailwind CSS 4, shadcn-vue, DM Mono + DM Serif Display (Google Fonts), Laravel/Inertia

**Design spec:** `docs/superpowers/specs/2026-04-08-home-page-receipt-redesign.md`

---

### Task 1: Switch Fonts — DM Mono Replaces Instrument Sans

**Files:**
- Modify: `resources/views/app.blade.php:9-11`
- Modify: `resources/css/app.css:12-16`

- [ ] **Step 1: Update Google Fonts link in Blade template**

In `resources/views/app.blade.php`, replace the Instrument Sans font imports with DM Mono. Keep DM Serif Display. Replace these three lines:

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&display=swap" rel="stylesheet">
```

With:

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@300;400;500&family=DM+Serif+Display&display=swap" rel="stylesheet">
```

- [ ] **Step 2: Update Tailwind font theme**

In `resources/css/app.css`, replace the `@theme` font block:

```css
@theme {
    --font-sans: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji',
        'Segoe UI Symbol', 'Noto Color Emoji';
    --font-display: 'DM Serif Display', 'Georgia', serif;
}
```

With:

```css
@theme {
    --font-sans: 'DM Mono', 'Courier New', ui-monospace, monospace;
    --font-display: 'DM Serif Display', 'Georgia', serif;
}
```

This makes DM Mono the default body font for the entire app via Tailwind's `font-sans` token. All existing text automatically switches.

- [ ] **Step 3: Verify fonts load**

Run: `npm run dev` and `php artisan serve`

Open browser, inspect any page. Confirm body text renders in DM Mono and that DM Serif Display still works for any `font-display` elements.

- [ ] **Step 4: Commit**

```bash
git add resources/views/app.blade.php resources/css/app.css
git commit -m "Switch body font from Instrument Sans to DM Mono"
```

---

### Task 2: Update Color Palette to Cool Steel

**Files:**
- Modify: `resources/css/app.css:56-89` (`:root` block)

- [ ] **Step 1: Replace the `:root` color tokens**

In `resources/css/app.css`, replace the `:root` block (lines 56-89) with the cool steel palette. Every neutral shifts from warm hue 80 to cool hue 260. Leave dark mode, chart, and sidebar tokens unchanged.

Replace:

```css
:root {
    --radius: 0.625rem;
    --background: oklch(0.995 0 0);
    --foreground: oklch(0.18 0.005 80);
    --card: oklch(0.97 0.003 80);
    --card-foreground: oklch(0.18 0.005 80);
    --popover: oklch(0.98 0.002 80);
    --popover-foreground: oklch(0.18 0.005 80);
    --primary: oklch(0.22 0.005 80);
    --primary-foreground: oklch(0.98 0 0);
    --secondary: oklch(0.95 0.003 80);
    --secondary-foreground: oklch(0.22 0.005 80);
    --muted: oklch(0.95 0.003 80);
    --muted-foreground: oklch(0.45 0.005 80);
    --accent: oklch(0.95 0.003 80);
    --accent-foreground: oklch(0.22 0.005 80);
    --destructive: oklch(0.577 0.245 27.325);
    --border: oklch(0.88 0.005 80);
    --input: oklch(0.88 0.005 80);
    --ring: oklch(0.65 0.005 80);
    --chart-1: oklch(0.646 0.222 41.116);
    --chart-2: oklch(0.6 0.118 184.704);
    --chart-3: oklch(0.398 0.07 227.392);
    --chart-4: oklch(0.828 0.189 84.429);
    --chart-5: oklch(0.769 0.188 70.08);
    --sidebar: oklch(0.985 0 0);
    --sidebar-foreground: oklch(0.145 0 0);
    --sidebar-primary: oklch(0.205 0 0);
    --sidebar-primary-foreground: oklch(0.985 0 0);
    --sidebar-accent: oklch(0.97 0 0);
    --sidebar-accent-foreground: oklch(0.205 0 0);
    --sidebar-border: oklch(0.922 0 0);
    --sidebar-ring: oklch(0.708 0 0);
}
```

With:

```css
:root {
    --radius: 0.625rem;
    --background: oklch(0.91 0.006 260);
    --foreground: oklch(0.13 0.008 260);
    --card: oklch(0.97 0.004 260);
    --card-foreground: oklch(0.13 0.008 260);
    --popover: oklch(0.97 0.004 260);
    --popover-foreground: oklch(0.13 0.008 260);
    --primary: oklch(0.20 0.008 260);
    --primary-foreground: oklch(0.97 0.004 260);
    --secondary: oklch(0.92 0.006 260);
    --secondary-foreground: oklch(0.20 0.008 260);
    --muted: oklch(0.92 0.006 260);
    --muted-foreground: oklch(0.58 0.008 260);
    --accent: oklch(0.92 0.006 260);
    --accent-foreground: oklch(0.20 0.008 260);
    --destructive: oklch(0.577 0.245 27.325);
    --border: oklch(0.82 0.006 260);
    --input: oklch(0.82 0.006 260);
    --ring: oklch(0.65 0.008 260);
    --chart-1: oklch(0.646 0.222 41.116);
    --chart-2: oklch(0.6 0.118 184.704);
    --chart-3: oklch(0.398 0.07 227.392);
    --chart-4: oklch(0.828 0.189 84.429);
    --chart-5: oklch(0.769 0.188 70.08);
    --sidebar: oklch(0.985 0 0);
    --sidebar-foreground: oklch(0.145 0 0);
    --sidebar-primary: oklch(0.205 0 0);
    --sidebar-primary-foreground: oklch(0.985 0 0);
    --sidebar-accent: oklch(0.97 0 0);
    --sidebar-accent-foreground: oklch(0.205 0 0);
    --sidebar-border: oklch(0.922 0 0);
    --sidebar-ring: oklch(0.708 0 0);
}
```

- [ ] **Step 2: Verify the palette**

Run dev servers. Browse `/recipes` and `/printers` to confirm the cool steel tones render correctly. Buttons, cards, borders, and text should all read as blue-gray, not beige.

- [ ] **Step 3: Commit**

```bash
git add resources/css/app.css
git commit -m "Update color palette from warm beige to cool steel"
```

---

### Task 3: Simplify the Navbar

**Files:**
- Modify: `resources/js/Layouts/AppLayout.vue`

- [ ] **Step 1: Rewrite AppLayout.vue**

Replace the entire file content with a minimal navbar that removes the brand name (it moves to the receipt) and centers the nav links with monospace receipt-style labels. Remove the `shadow-sm` class.

```vue
<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen bg-background">
        <nav>
            <div class="mx-auto flex items-center justify-center gap-6 px-4 py-4 sm:px-6 lg:px-8">
                <Link
                    href="/recipes"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Recipes
                </Link>
                <Link
                    href="/recipes/create"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Add Recipe
                </Link>
                <Link
                    href="/printers"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Printers
                </Link>
            </div>
        </nav>

        <main>
            <slot />
        </main>
    </div>
</template>
```

- [ ] **Step 2: Verify all pages still render**

Browse `/`, `/recipes`, `/recipes/create`, `/printers`. The navbar should show three centered monospace links with no brand name and no shadow.

- [ ] **Step 3: Commit**

```bash
git add resources/js/Layouts/AppLayout.vue
git commit -m "Simplify navbar to centered monospace links"
```

---

### Task 4: Update Route to Pass Home Page Data

**Files:**
- Modify: `routes/web.php:8-10`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/HomePageTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads_with_recipe_and_printer_data(): void
    {
        Recipe::create([
            'title' => 'Pasta Carbonara',
            'source_url' => 'https://example.com/carbonara',
        ]);

        Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
            'paper_width' => 80,
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('recentRecipes', 1)
            ->where('recipeCount', 1)
            ->where('printerCount', 1)
            ->where('recentRecipes.0.title', 'Pasta Carbonara')
        );
    }

    public function test_home_page_loads_with_empty_state(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('recentRecipes', 0)
            ->where('recipeCount', 0)
            ->where('printerCount', 0)
        );
    }

    public function test_home_page_limits_recent_recipes_to_five(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            Recipe::create([
                'title' => "Recipe {$i}",
                'source_url' => "https://example.com/recipe-{$i}",
            ]);
        }

        $response = $this->get('/');

        $response->assertInertia(fn ($page) => $page
            ->has('recentRecipes', 5)
            ->where('recipeCount', 7)
        );
    }

    public function test_recent_recipes_are_ordered_newest_first(): void
    {
        $old = Recipe::create([
            'title' => 'Old Recipe',
            'source_url' => 'https://example.com/old',
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        $new = Recipe::create([
            'title' => 'New Recipe',
            'source_url' => 'https://example.com/new',
        ]);

        $response = $this->get('/');

        $response->assertInertia(fn ($page) => $page
            ->where('recentRecipes.0.title', 'New Recipe')
            ->where('recentRecipes.1.title', 'Old Recipe')
        );
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/HomePageTest.php`

Expected: All 4 tests fail because the `/` route does not pass `recentRecipes`, `recipeCount`, or `printerCount`.

- [ ] **Step 3: Update the route closure**

In `routes/web.php`, add the model imports and update the `/` route closure:

```php
<?php

use App\Http\Controllers\PrinterController;
use App\Http\Controllers\RecipeController;
use App\Models\Printer;
use App\Models\Recipe;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home', [
        'recentRecipes' => Recipe::query()
            ->select('id', 'title', 'created_at')
            ->latest()
            ->take(5)
            ->get(),
        'recipeCount' => Recipe::count(),
        'printerCount' => Printer::count(),
    ]);
});

Route::resource('recipes', RecipeController::class)->only([
    'index', 'create', 'store', 'show', 'destroy',
]);

Route::post('recipes/{recipe}/reparse', [RecipeController::class, 'reparse'])
    ->name('recipes.reparse');

Route::post('recipes/{recipe}/print', [RecipeController::class, 'print'])
    ->name('recipes.print');

Route::get('printers', [PrinterController::class, 'index'])->name('printers.index');
Route::post('printers', [PrinterController::class, 'store'])->name('printers.store');
Route::put('printers/{printer}', [PrinterController::class, 'update'])->name('printers.update');
Route::delete('printers/{printer}', [PrinterController::class, 'destroy'])->name('printers.destroy');
Route::patch('printers/{printer}/default', [PrinterController::class, 'setDefault'])->name('printers.setDefault');
Route::post('printers/{printer}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/HomePageTest.php`

Expected: All 4 tests PASS.

- [ ] **Step 5: Commit**

```bash
git add tests/Feature/HomePageTest.php routes/web.php
git commit -m "Pass recent recipes and counts to home page"
```

---

### Task 5: Rewrite Home Page as Receipt

**Files:**
- Modify: `resources/js/Pages/Home.vue`

- [ ] **Step 1: Rewrite Home.vue**

Replace the entire file with the receipt layout:

```vue
<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    recentRecipes: {
        type: Array,
        required: true,
    },
    recipeCount: {
        type: Number,
        required: true,
    },
    printerCount: {
        type: Number,
        required: true,
    },
});

function formatDate(dateString) {
    const date = new Date(dateString);
    return `${String(date.getMonth() + 1).padStart(2, '0')}/${String(date.getDate()).padStart(2, '0')}`;
}
</script>

<template>
    <AppLayout>
        <Head title="Home" />

        <div class="flex justify-center px-4 py-12 sm:py-20">
            <div class="receipt">
                <!-- Perforated top edge -->
                <div class="perf-edge" />

                <div class="px-9 py-8">
                    <!-- Brand -->
                    <div class="text-center">
                        <h1 class="font-display text-[26px] text-foreground">
                            Mise En Place
                        </h1>
                        <p class="mt-1.5 text-[11px] font-light tracking-wide text-muted-foreground">
                            Every ingredient, in its place.
                        </p>
                    </div>

                    <!-- Separator -->
                    <hr class="my-5 border-t border-dashed border-border">

                    <!-- Section label -->
                    <p class="mb-3 text-[10px] font-medium uppercase tracking-[2px] text-muted-foreground">
                        Recent Recipes
                    </p>

                    <!-- Recipe list -->
                    <div v-if="recentRecipes.length > 0" class="space-y-0">
                        <Link
                            v-for="recipe in recentRecipes"
                            :key="recipe.id"
                            :href="`/recipes/${recipe.id}`"
                            class="flex items-baseline gap-2 py-1.5 text-[12px] text-foreground hover:text-foreground/70 transition-colors"
                        >
                            <span class="shrink-0">{{ recipe.title }}</span>
                            <span class="flex-1 border-b border-dotted border-border min-w-4 relative -top-0.5" />
                            <span class="shrink-0 text-[10px] font-light text-muted-foreground">
                                {{ formatDate(recipe.created_at) }}
                            </span>
                        </Link>
                    </div>

                    <!-- Empty state -->
                    <p v-else class="py-4 text-center text-[11px] font-light text-muted-foreground">
                        No recipes yet
                    </p>

                    <!-- Separator -->
                    <hr class="my-5 border-t border-dashed border-border">

                    <!-- Footer -->
                    <p class="text-center text-[10px] font-light tracking-wide text-muted-foreground">
                        {{ recipeCount }} {{ recipeCount === 1 ? 'recipe' : 'recipes' }}
                        &middot;
                        {{ printerCount }} {{ printerCount === 1 ? 'printer' : 'printers' }}
                    </p>
                </div>

                <!-- Perforated bottom edge -->
                <div class="perf-edge" />
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.receipt {
    width: 100%;
    max-width: 400px;
    background: var(--card);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.07), 0 8px 24px rgba(0, 0, 0, 0.05);
}

.perf-edge {
    height: 10px;
    background: repeating-linear-gradient(
        90deg,
        transparent 0px,
        transparent 5px,
        var(--background) 5px,
        var(--background) 7px,
        transparent 7px,
        transparent 12px
    );
}
</style>
```

- [ ] **Step 2: Verify in browser**

Run dev servers. Visit `/`. Confirm:
- Receipt is centered on the steel background
- Brand name is in DM Serif Display
- Tagline appears below in small muted mono
- Recent recipes list shows with dotted leaders and dates
- Perforated edges render at top and bottom
- Clicking a recipe navigates to its show page

- [ ] **Step 3: Verify empty state**

If you have recipes in the DB, temporarily check the empty state by inspecting the component or clearing the DB. Confirm "No recipes yet" shows centered and muted.

- [ ] **Step 4: Commit**

```bash
git add resources/js/Pages/Home.vue
git commit -m "Rewrite home page as receipt-styled dashboard"
```

---

### Task 6: Verify Existing Pages and Run Full Test Suite

**Files:**
- No files modified (verification only)

- [ ] **Step 1: Run the full test suite**

Run: `php artisan test`

Expected: All tests pass, including the new `HomePageTest` and all existing tests.

- [ ] **Step 2: Browse existing pages**

Visit each page and confirm the cool steel palette and DM Mono font render correctly:
- `/recipes` - Recipe index
- `/recipes/create` - Add recipe form
- `/printers` - Printer management

Check that buttons, inputs, cards, dialogs, and text all look intentional with the new palette. No broken colors or unreadable text.

- [ ] **Step 3: Run Laravel Pint**

Run: `./vendor/bin/pint --test`

Expected: No formatting issues. If there are issues, fix them with `./vendor/bin/pint` and commit.

- [ ] **Step 4: Commit any fixes (if needed)**

```bash
git add -A
git commit -m "Fix formatting issues from Pint"
```

Only create this commit if Pint found issues. Skip if clean.
