<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ReceiptPreview from '@/components/ReceiptPreview.vue';
import { ExternalLink } from 'lucide-vue-next';

const props = defineProps({
    recipe: {
        type: Object,
        required: true,
    },
    lineWidth: {
        type: Number,
        default: 42,
    },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const reparsing = ref(false);
const printing = ref(false);
const deleting = ref(false);
const showPreview = ref(true);

const sectionLabels = {
    produce: 'Produce',
    meat_seafood: 'Meat & Seafood',
    dairy: 'Dairy',
    pantry: 'Pantry',
    spices: 'Spices',
    other: 'Other',
};

function reparse() {
    reparsing.value = true;
    router.post(`/recipes/${props.recipe.id}/reparse`, {}, {
        onFinish: () => reparsing.value = false,
    });
}

function printRecipe() {
    printing.value = true;
    router.post(`/recipes/${props.recipe.id}/print`, {}, {
        onFinish: () => printing.value = false,
    });
}

function deleteRecipe() {
    if (!confirm('Delete this recipe?')) return;
    deleting.value = true;
    router.delete(`/recipes/${props.recipe.id}`);
}
</script>

<template>
    <AppLayout>
        <Head :title="recipe.title" />

        <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
            <!-- Flash messages -->
            <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
                <p class="text-sm text-green-800">{{ flashSuccess }}</p>
            </div>
            <div v-if="flashError" class="mb-4 rounded-md border border-destructive/50 bg-destructive/10 p-3">
                <p class="text-sm text-destructive">{{ flashError }}</p>
            </div>

            <!-- Header -->
            <div class="flex items-start justify-between mb-6">
                <div>
                    <h1 class="font-display text-2xl">{{ recipe.title }}</h1>
                    <div class="flex flex-wrap gap-3 mt-1 text-sm text-muted-foreground">
                        <a
                            v-if="recipe.source_url"
                            :href="recipe.source_url"
                            target="_blank"
                            class="inline-flex items-center gap-1 underline underline-offset-2 hover:text-foreground"
                        >
                            Source <ExternalLink class="size-3" />
                        </a>
                        <span v-if="recipe.parsed_data?.servings">{{ recipe.parsed_data.servings }}</span>
                        <span v-if="recipe.parsed_data?.prep_time">Prep: {{ recipe.parsed_data.prep_time }}</span>
                        <span v-if="recipe.parsed_data?.cook_time">Cook: {{ recipe.parsed_data.cook_time }}</span>
                    </div>
                </div>
                <div class="flex gap-2 shrink-0">
                    <Button
                        variant="outline"
                        size="sm"
                        @click="showPreview = !showPreview"
                    >
                        {{ showPreview ? 'Browser View' : 'Print Preview' }}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        @click="reparse"
                        :disabled="reparsing"
                    >
                        {{ reparsing ? 'Re-parsing...' : 'Re-parse' }}
                    </Button>
                    <Button
                        size="sm"
                        @click="printRecipe"
                        :disabled="printing"
                    >
                        {{ printing ? 'Printing...' : 'Print' }}
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        class="text-destructive hover:text-destructive"
                        @click="deleteRecipe"
                        :disabled="deleting"
                    >
                        Delete
                    </Button>
                </div>
            </div>

            <div v-if="!showPreview" class="grid gap-6 lg:grid-cols-3">
                <!-- Shopping List -->
                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base uppercase tracking-wide">Shopping List</CardTitle>
                    </CardHeader>
                    <CardContent v-if="recipe.shopping_list" class="space-y-4">
                        <div
                            v-for="(items, section) in recipe.shopping_list"
                            :key="section"
                        >
                            <template v-if="items && items.length > 0">
                                <h3 class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-1.5">
                                    {{ sectionLabels[section] || section }}
                                </h3>
                                <ul class="space-y-1">
                                    <li
                                        v-for="(item, i) in items"
                                        :key="i"
                                        class="text-sm flex gap-2"
                                    >
                                        <span class="font-medium shrink-0">{{ item.quantity }}</span>
                                        <span>{{ item.item }}</span>
                                    </li>
                                </ul>
                            </template>
                        </div>
                    </CardContent>
                    <CardContent v-else>
                        <p class="text-sm text-muted-foreground">Not yet parsed</p>
                    </CardContent>
                </Card>

                <!-- Mise En Place -->
                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base uppercase tracking-wide">Mise En Place</CardTitle>
                    </CardHeader>
                    <CardContent v-if="recipe.mise_en_place && recipe.mise_en_place.length > 0" class="space-y-5">
                        <div
                            v-for="group in recipe.mise_en_place"
                            :key="group.step"
                            class="border-l-2 border-primary/20 pl-3"
                        >
                            <h3 class="text-sm font-semibold mb-1.5">
                                Step {{ group.step }}
                                <span v-if="group.label" class="font-normal text-muted-foreground">
                                    &mdash; {{ group.label }}
                                </span>
                            </h3>
                            <!-- Dry ingredients -->
                            <ul v-if="group.dry && group.dry.length > 0" class="space-y-0.5 mb-1">
                                <li
                                    v-for="(item, i) in group.dry"
                                    :key="'dry-' + i"
                                    class="text-sm flex gap-2"
                                >
                                    <span class="font-medium shrink-0">{{ item.quantity }}</span>
                                    <span>
                                        {{ item.ingredient }}
                                        <span v-if="item.prep" class="text-muted-foreground">({{ item.prep }})</span>
                                    </span>
                                </li>
                            </ul>
                            <!-- Divider if both dry and wet -->
                            <div
                                v-if="group.dry?.length > 0 && group.wet?.length > 0"
                                class="border-t border-dashed border-border my-1.5"
                            />
                            <!-- Wet ingredients -->
                            <ul v-if="group.wet && group.wet.length > 0" class="space-y-0.5">
                                <li
                                    v-for="(item, i) in group.wet"
                                    :key="'wet-' + i"
                                    class="text-sm flex gap-2"
                                >
                                    <span class="font-medium shrink-0">{{ item.quantity }}</span>
                                    <span>
                                        {{ item.ingredient }}
                                        <span v-if="item.prep" class="text-muted-foreground">({{ item.prep }})</span>
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </CardContent>
                    <CardContent v-else>
                        <p class="text-sm text-muted-foreground">Not yet parsed</p>
                    </CardContent>
                </Card>

                <!-- Cooking Steps -->
                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base uppercase tracking-wide">Cooking Steps</CardTitle>
                    </CardHeader>
                    <CardContent v-if="recipe.cooking_steps && recipe.cooking_steps.length > 0" class="space-y-4">
                        <div
                            v-for="step in recipe.cooking_steps"
                            :key="step.step"
                        >
                            <h3 class="text-sm font-semibold mb-0.5">Step {{ step.step }}</h3>
                            <p class="text-sm leading-relaxed">{{ step.instruction }}</p>
                        </div>
                    </CardContent>
                    <CardContent v-else>
                        <p class="text-sm text-muted-foreground">Not yet parsed</p>
                    </CardContent>
                </Card>
            </div>

            <!-- Receipt Preview — 3 up -->
            <div v-else class="grid gap-6 lg:grid-cols-3">
                <ReceiptPreview :recipe="recipe" section="shopping_list" :line-width="lineWidth" />
                <ReceiptPreview :recipe="recipe" section="mise_en_place" :line-width="lineWidth" />
                <ReceiptPreview :recipe="recipe" section="cooking_steps" :line-width="lineWidth" />
            </div>
        </div>
    </AppLayout>
</template>
