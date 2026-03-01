<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

defineProps({
    recipes: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <AppLayout>
        <Head title="Recipes" />

        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold">Recipes</h1>
            <Button as-child>
                <Link href="/recipes/create">Add Recipe</Link>
            </Button>
        </div>

        <div v-if="recipes.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No recipes yet.</p>
            <Button variant="link" as-child class="mt-2">
                <Link href="/recipes/create">Add your first recipe</Link>
            </Button>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="recipe in recipes"
                :key="recipe.id"
                :href="`/recipes/${recipe.id}`"
                class="block"
            >
                <Card class="hover:bg-accent/50 transition-colors">
                    <CardHeader>
                        <CardTitle class="text-base">{{ recipe.title }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p v-if="recipe.source_url" class="text-sm text-muted-foreground truncate">
                            {{ recipe.source_url }}
                        </p>
                    </CardContent>
                </Card>
            </Link>
        </div>
    </AppLayout>
</template>
