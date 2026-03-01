<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen bg-background">
        <nav class="border-b border-border">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-14 items-center justify-between">
                    <Link href="/" class="text-lg font-semibold text-foreground">
                        Mise En Place
                    </Link>
                    <div class="flex items-center gap-4">
                        <Link
                            href="/recipes"
                            class="text-sm text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Recipes
                        </Link>
                        <Link
                            href="/printers"
                            class="text-sm text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Printers
                        </Link>
                        <Link
                            href="/recipes/create"
                            class="text-sm text-muted-foreground hover:text-foreground transition-colors"
                        >
                            Add Recipe
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
            <slot />
        </main>
    </div>
</template>
