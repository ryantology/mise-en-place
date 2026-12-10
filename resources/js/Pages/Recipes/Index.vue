<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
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
const flashError = computed(() => page.props.flash?.error);
const isAdmin = computed(() => page.props.auth?.user?.is_admin);

const importInput = ref(null);
const importForm = useForm({ file: null });

function chooseImportFile() {
    importInput.value?.click();
}

function importRecipes(event) {
    const file = event.target.files?.[0];
    event.target.value = '';

    if (!file) return;

    importForm.file = file;
    importForm.post('/recipes/import', {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => importForm.reset(),
    });
}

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

        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
            <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
                <p class="text-sm text-green-800">{{ flashSuccess }}</p>
            </div>

            <div v-if="flashError || importForm.errors.file" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3">
                <p class="text-sm text-red-800">{{ importForm.errors.file || flashError }}</p>
            </div>

            <div class="flex items-center justify-between mb-6">
                <h1 class="font-display text-2xl">Recipes</h1>
                <div class="flex items-center gap-2">
                    <template v-if="isAdmin">
                        <Button variant="outline" as-child>
                            <a href="/recipes/export" download>Export</a>
                        </Button>
                        <Button variant="outline" :disabled="importForm.processing" @click="chooseImportFile">
                            {{ importForm.processing ? 'Importing...' : 'Import' }}
                        </Button>
                        <input
                            ref="importInput"
                            type="file"
                            accept="application/json,.json"
                            class="hidden"
                            @change="importRecipes"
                        />
                    </template>
                    <Button as-child>
                        <Link href="/recipes/create">Add Recipe</Link>
                    </Button>
                </div>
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
                    <Card class="hover:bg-accent/50 transition-colors h-full flex flex-col">
                        <CardHeader class="flex-1">
                            <CardTitle class="font-display text-base font-normal">{{ recipe.title }}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p class="text-xs text-muted-foreground">
                                {{ new Date(recipe.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) }}
                            </p>
                        </CardContent>
                    </Card>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
