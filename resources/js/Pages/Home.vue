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
                            <span class="truncate">{{ recipe.title }}</span>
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
