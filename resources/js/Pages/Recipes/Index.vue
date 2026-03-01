<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const props = defineProps({
    recipes: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);

const search = ref('');

const filteredRecipes = computed(() => {
    if (!search.value) return props.recipes;
    const query = search.value.toLowerCase();
    return props.recipes.filter(recipe =>
        recipe.title.toLowerCase().includes(query) ||
        (recipe.source_url && recipe.source_url.toLowerCase().includes(query))
    );
});
</script>

<template>
    <AppLayout>
        <Head title="Recipes" />

        <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
            <p class="text-sm text-green-800">{{ flashSuccess }}</p>
        </div>

        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold">Recipes</h1>
            <Button as-child>
                <Link href="/recipes/create">Add Recipe</Link>
            </Button>
        </div>

        <!-- Search -->
        <div v-if="recipes.length > 0" class="mb-4">
            <Input
                v-model="search"
                type="search"
                placeholder="Search recipes..."
                class="max-w-sm"
            />
        </div>

        <div v-if="recipes.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No recipes yet.</p>
            <Button variant="link" as-child class="mt-2">
                <Link href="/recipes/create">Add your first recipe</Link>
            </Button>
        </div>

        <div v-else-if="filteredRecipes.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No recipes match "{{ search }}"</p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="recipe in filteredRecipes"
                :key="recipe.id"
                :href="`/recipes/${recipe.id}`"
                class="block"
            >
                <Card class="hover:bg-accent/50 transition-colors h-full">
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
