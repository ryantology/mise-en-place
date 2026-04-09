<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen bg-background">
        <nav>
            <div class="mx-auto flex items-center justify-center gap-6 px-4 py-4 sm:px-6 lg:px-8">
                <Link
                    href="/"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Home
                </Link>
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
