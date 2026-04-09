# Home Page Redesign Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Redesign the home page with a "Prep Station" skeuomorphic aesthetic — brushed steel textures, monochrome palette, chaos-to-order decorative accents, and three prep container feature cards.

**Architecture:** Frontend-only changes. Modify the Home.vue page component, refine AppLayout.vue navbar, and update app.css with new design tokens. Add a display font for headlines. All decorative elements are pure CSS.

**Tech Stack:** Vue 3 (Composition API), Tailwind CSS 4, shadcn-vue components, Google Fonts

**Design doc:** `docs/plans/2026-03-02-home-page-redesign-design.md`

---

### Task 1: Add Display Font

**Files:**
- Modify: `resources/views/app.blade.php:8-9`
- Modify: `resources/css/app.css:12-15`

**Step 1: Add Google Fonts link to Blade template**

In `resources/views/app.blade.php`, add the font preconnect and stylesheet links before the `@vite` directive:

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&display=swap" rel="stylesheet">
```

DM Serif Display has warm, engraved character — like stamped metal or a restaurant menu header. It pairs well with Instrument Sans for body text.

**Step 2: Register the display font in Tailwind theme**

In `resources/css/app.css`, update the `@theme` block to add a display font family:

```css
@theme {
    --font-sans: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji',
        'Segoe UI Symbol', 'Noto Color Emoji';
    --font-display: 'DM Serif Display', 'Georgia', serif;
}
```

This makes `font-display` available as a Tailwind utility class.

**Step 3: Verify the font loads**

Run: `npm run dev` and `php artisan serve`
Open the browser, inspect the page, confirm "DM Serif Display" appears in the font stack.

**Step 4: Commit**

```bash
git add resources/views/app.blade.php resources/css/app.css
git commit -m "Add DM Serif Display font for headlines"
```

---

### Task 2: Update Design Tokens — Steel Palette

**Files:**
- Modify: `resources/css/app.css:55-88` (`:root` block)

**Step 1: Update the light-mode CSS custom properties**

Replace the `:root` color values with the warm steel palette. Keep existing variable names so all shadcn-vue components continue to work. Key changes:

```css
:root {
    --radius: 0.625rem;
    --background: oklch(0.95 0.003 80);
    --foreground: oklch(0.18 0.005 80);
    --card: oklch(0.97 0.003 80);
    --card-foreground: oklch(0.18 0.005 80);
    --popover: oklch(0.97 0.003 80);
    --popover-foreground: oklch(0.18 0.005 80);
    --primary: oklch(0.22 0.005 80);
    --primary-foreground: oklch(0.96 0.003 80);
    --secondary: oklch(0.92 0.003 80);
    --secondary-foreground: oklch(0.22 0.005 80);
    --muted: oklch(0.92 0.003 80);
    --muted-foreground: oklch(0.50 0.005 80);
    --accent: oklch(0.92 0.003 80);
    --accent-foreground: oklch(0.22 0.005 80);
    --destructive: oklch(0.577 0.245 27.325);
    --border: oklch(0.88 0.005 80);
    --input: oklch(0.88 0.005 80);
    --ring: oklch(0.65 0.005 80);
}
```

The key difference: every neutral now carries a tiny warm chroma (`0.003-0.005`) at hue 80 (warm yellow-brown), giving the whole palette a subtle steel warmth instead of pure neutral gray.

**Step 2: Verify the palette**

Run dev servers, browse through existing pages (Recipes, Printers) to make sure nothing looks broken. The change should be very subtle — slightly warmer grays throughout.

**Step 3: Commit**

```bash
git add resources/css/app.css
git commit -m "Shift color palette to warm steel tones"
```

---

### Task 3: Refine the Navbar

**Files:**
- Modify: `resources/js/Layouts/AppLayout.vue`

**Step 1: Update the navbar styling**

Replace the current navbar in `AppLayout.vue`. Changes:
- Replace `border-b border-border` with a subtle shadow
- Make it slightly taller (`h-16` instead of `h-14`)
- Brand name uses display font (`font-display`)
- Nav links get `font-medium` weight
- Widen the max-width to `max-w-6xl`

```vue
<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen bg-background">
        <nav class="shadow-sm">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-16 items-center justify-between">
                    <Link href="/" class="font-display text-xl text-foreground">
                        Mise En Place
                    </Link>
                    <div class="flex items-center gap-6">
                        <Link
                            href="/recipes"
                            class="text-sm font-medium text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Recipes
                        </Link>
                        <Link
                            href="/printers"
                            class="text-sm font-medium text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Printers
                        </Link>
                        <Link
                            href="/recipes/create"
                            class="text-sm font-medium text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Add Recipe
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <main>
            <slot />
        </main>
    </div>
</template>
```

Note: `<main>` no longer has `mx-auto max-w-5xl` — the Home page will manage its own widths since the hero is full-bleed. Other pages will need their own max-width wrappers (or we add them inline on each page). Check existing pages still look correct.

**Step 2: Verify existing pages**

Browse `/recipes` and `/printers` to make sure they still look good without the `<main>` max-width. If they need it, add `mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8` wrappers to each page's own template.

**Step 3: Add max-width wrappers to existing pages if needed**

If removing the main wrapper breaks other pages, wrap their content. For example in `Recipes/Index.vue`, `Recipes/Create.vue`, `Recipes/Show.vue`, and `Printers/Index.vue`, add:

```vue
<div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- existing page content -->
</div>
```

**Step 4: Commit**

```bash
git add resources/js/Layouts/AppLayout.vue resources/js/Pages/
git commit -m "Refine navbar with display font and subtle shadow"
```

---

### Task 4: Build the Hero Section

**Files:**
- Modify: `resources/js/Pages/Home.vue`

**Step 1: Rewrite Home.vue with the hero section**

This is the core of the redesign. The hero section has:
- Full-width background with a subtle brushed-steel CSS texture
- Large headline in display font
- Subtitle in muted body text
- Two CTA buttons
- Chaos accent decorations (CSS pseudo-elements: small circles and angled lines at very low opacity)

```vue
<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
</script>

<template>
    <AppLayout>
        <Head title="Home" />

        <!-- Hero Section -->
        <section class="relative overflow-hidden py-28 sm:py-36">
            <!-- Brushed steel texture overlay -->
            <div
                class="pointer-events-none absolute inset-0"
                style="
                    background: repeating-linear-gradient(
                        90deg,
                        transparent,
                        transparent 2px,
                        oklch(0.5 0 0 / 0.015) 2px,
                        oklch(0.5 0 0 / 0.015) 4px
                    );
                "
            />

            <!-- Chaos accents — scattered spice / herb stems -->
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <!-- Peppercorns — small circles -->
                <div class="absolute top-[12%] left-[8%] size-2 rounded-full bg-foreground/[0.07] rotate-12" />
                <div class="absolute top-[18%] left-[11%] size-1.5 rounded-full bg-foreground/[0.05]" />
                <div class="absolute top-[8%] right-[12%] size-2.5 rounded-full bg-foreground/[0.06] -rotate-6" />
                <div class="absolute bottom-[15%] right-[9%] size-1.5 rounded-full bg-foreground/[0.08]" />
                <div class="absolute bottom-[22%] left-[15%] size-2 rounded-full bg-foreground/[0.05] rotate-45" />
                <div class="absolute top-[30%] right-[18%] size-1 rounded-full bg-foreground/[0.07]" />

                <!-- Herb stems — thin angled lines -->
                <div class="absolute top-[20%] left-[5%] h-8 w-px bg-foreground/[0.06] rotate-[25deg]" />
                <div class="absolute top-[10%] right-[7%] h-10 w-px bg-foreground/[0.05] -rotate-[35deg]" />
                <div class="absolute bottom-[18%] right-[14%] h-6 w-px bg-foreground/[0.07] rotate-[60deg]" />
                <div class="absolute bottom-[25%] left-[10%] h-7 w-px bg-foreground/[0.04] -rotate-[15deg]" />
            </div>

            <!-- Hero content -->
            <div class="relative mx-auto max-w-3xl px-4 text-center sm:px-6">
                <h1 class="font-display text-5xl tracking-tight text-foreground sm:text-6xl">
                    Every recipe, in its place.
                </h1>
                <p class="mx-auto mt-5 max-w-xl text-lg text-muted-foreground">
                    Paste a recipe URL. Get three clean sections: shopping list, prep, and steps.
                </p>
                <div class="mt-10 flex items-center justify-center gap-4">
                    <Button as-child size="lg" class="shadow-inner">
                        <Link href="/recipes/create">Add a Recipe</Link>
                    </Button>
                    <Button variant="outline" as-child size="lg">
                        <Link href="/recipes">View Recipes</Link>
                    </Button>
                </div>
            </div>
        </section>
    </AppLayout>
</template>
```

**Step 2: Verify in browser**

Run dev servers, check the hero at multiple viewport widths. The chaos accents should be barely visible — atmospheric, not distracting. The brushed steel texture should be subtle.

**Step 3: Commit**

```bash
git add resources/js/Pages/Home.vue
git commit -m "Build hero section with chaos accents and steel texture"
```

---

### Task 5: Build the Feature Cards — Prep Containers

**Files:**
- Modify: `resources/js/Pages/Home.vue`

**Step 1: Add the three prep container cards below the hero**

Append after the hero `</section>`. Each card is styled as a stainless steel container with inner shadow, metallic top-edge highlight, and stamped label. Icons are inline SVGs (simple line art).

```vue
<!-- Feature Cards — Prep Containers -->
<section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
    <div class="grid gap-8 sm:grid-cols-3">
        <!-- Shopping List -->
        <div class="rounded-xl border border-border/60 bg-card p-8 shadow-inner
                    ring-1 ring-inset ring-white/40">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
                Shopping List
            </p>
            <p class="mt-3 text-sm text-muted-foreground/80">
                Ingredients organized by category — produce, proteins, pantry — so you never backtrack through the store.
            </p>
            <div class="mt-6 flex justify-center">
                <svg class="size-8 text-muted-foreground/30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </div>
        </div>

        <!-- Mise En Place -->
        <div class="rounded-xl border border-border/60 bg-card p-8 shadow-inner
                    ring-1 ring-inset ring-white/40">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
                Mise En Place
            </p>
            <p class="mt-3 text-sm text-muted-foreground/80">
                Everything measured, chopped, and ready before you turn on the heat. The prep that makes cooking effortless.
            </p>
            <div class="mt-6 flex justify-center">
                <svg class="size-8 text-muted-foreground/30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <circle cx="8" cy="8" r="3" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="16" cy="8" r="3" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="12" cy="16" r="3" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </div>
        </div>

        <!-- Cooking Steps -->
        <div class="rounded-xl border border-border/60 bg-card p-8 shadow-inner
                    ring-1 ring-inset ring-white/40">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
                Cooking Steps
            </p>
            <p class="mt-3 text-sm text-muted-foreground/80">
                Clear, numbered instructions — no scrolling past life stories. Just the steps, in order.
            </p>
            <div class="mt-6 flex justify-center">
                <svg class="size-8 text-muted-foreground/30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M4 6h16M4 12h16M4 18h12" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </div>
        </div>
    </div>
</section>
```

**Step 2: Verify cards at different viewport widths**

Check desktop (3 columns), tablet, and mobile (stacked). The inner shadow and ring-inset should give a subtle "basin" effect. The white/40 ring creates a metallic highlight on the top edge.

**Step 3: Commit**

```bash
git add resources/js/Pages/Home.vue
git commit -m "Add three prep container feature cards"
```

---

### Task 6: Build the "How It Works" Flow

**Files:**
- Modify: `resources/js/Pages/Home.vue`

**Step 1: Add the process flow section below feature cards**

A horizontal three-step diagram connected by dashed lines. Each step has an icon and label. On mobile, it stacks vertically.

```vue
<!-- How It Works -->
<section class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
    <div class="flex flex-col items-center gap-6 sm:flex-row sm:justify-between sm:gap-0">
        <!-- Step 1: Paste URL -->
        <div class="flex flex-col items-center gap-2">
            <svg class="size-6 text-muted-foreground/50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M10.172 13.828a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span class="text-xs font-medium uppercase tracking-widest text-muted-foreground">Paste URL</span>
        </div>

        <!-- Connector -->
        <div class="hidden h-px flex-1 border-t border-dashed border-border sm:block" />

        <!-- Step 2: AI Formats -->
        <div class="flex flex-col items-center gap-2">
            <svg class="size-6 text-muted-foreground/50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span class="text-xs font-medium uppercase tracking-widest text-muted-foreground">AI Formats</span>
        </div>

        <!-- Connector -->
        <div class="hidden h-px flex-1 border-t border-dashed border-border sm:block" />

        <!-- Step 3: Print -->
        <div class="flex flex-col items-center gap-2">
            <svg class="size-6 text-muted-foreground/50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span class="text-xs font-medium uppercase tracking-widest text-muted-foreground">Print</span>
        </div>
    </div>
</section>
```

**Step 2: Verify the flow**

Desktop: three steps in a row with dashed connectors. Mobile: stacked vertically, connectors hidden.

**Step 3: Commit**

```bash
git add resources/js/Pages/Home.vue
git commit -m "Add how-it-works process flow"
```

---

### Task 7: Add the Bottom CTA

**Files:**
- Modify: `resources/js/Pages/Home.vue`

**Step 1: Add a quiet bottom CTA below the flow**

```vue
<!-- Bottom CTA -->
<section class="pb-20 pt-4 text-center">
    <Button variant="outline" as-child>
        <Link href="/recipes/create">Add a Recipe</Link>
    </Button>
</section>
```

**Step 2: Verify the full page flow**

Scroll through the entire page: hero → cards → how-it-works → bottom CTA. Everything should feel cohesive and unhurried.

**Step 3: Commit**

```bash
git add resources/js/Pages/Home.vue
git commit -m "Add bottom CTA to home page"
```

---

### Task 8: Responsive Polish & Final Review

**Files:**
- Modify: `resources/js/Pages/Home.vue` (if adjustments needed)
- Modify: `resources/js/Layouts/AppLayout.vue` (if adjustments needed)

**Step 1: Test at mobile, tablet, and desktop breakpoints**

Check these things:
- Hero text doesn't overflow on small screens
- Cards stack cleanly on mobile
- How-it-works connectors hide on mobile
- Navbar doesn't wrap awkwardly
- Chaos accents don't land on top of text at narrow widths
- Overall spacing feels right at all sizes

**Step 2: Adjust any spacing or positioning issues found**

Fix any problems found in Step 1. Common fixes might include:
- Adjusting chaos accent positions for narrow screens (hide some on mobile with `hidden sm:block`)
- Tweaking hero padding on mobile
- Adjusting card padding or text sizes

**Step 3: Run Laravel Pint and verify no PHP changes are needed**

```bash
./vendor/bin/pint --test
```

**Step 4: Final commit**

```bash
git add -A
git commit -m "Polish responsive layout for home page redesign"
```

**Step 5: Push and open PR**

```bash
git push -u origin feature/home-page-redesign
gh pr create --title "Redesign home page with prep station aesthetic" --body "$(cat <<'EOF'
## Summary
- Redesigned the home page with a skeuomorphic "prep station" aesthetic
- Added brushed steel texture, chaos-to-order decorative accents, and warm monochrome palette
- Three feature cards styled as stainless steel prep containers
- Simple "how it works" process flow
- Refined navbar with display font and subtle shadow

## Test plan
- [ ] Verify home page renders correctly at mobile, tablet, and desktop widths
- [ ] Verify existing pages (Recipes, Printers) still look correct with palette changes
- [ ] Verify DM Serif Display font loads correctly
- [ ] Check chaos accents are subtle and atmospheric, not distracting
EOF
)"
```
