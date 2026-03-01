<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

const props = defineProps({
    recipe: {
        type: Object,
        required: true,
    },
});

const sectionLabels = {
    produce: 'Produce',
    meat_seafood: 'Meat & Seafood',
    dairy: 'Dairy',
    pantry: 'Pantry',
    spices: 'Spices',
    other: 'Other',
};
</script>

<template>
    <AppLayout>
        <Head :title="recipe.title" />

        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold">{{ recipe.title }}</h1>
                <div class="flex gap-3 mt-1 text-sm text-muted-foreground">
                    <a
                        v-if="recipe.source_url"
                        :href="recipe.source_url"
                        target="_blank"
                        class="hover:underline"
                    >
                        Source
                    </a>
                    <span v-if="recipe.parsed_data?.servings">{{ recipe.parsed_data.servings }}</span>
                    <span v-if="recipe.parsed_data?.prep_time">Prep: {{ recipe.parsed_data.prep_time }}</span>
                    <span v-if="recipe.parsed_data?.cook_time">Cook: {{ recipe.parsed_data.cook_time }}</span>
                </div>
            </div>
            <Button disabled>Print</Button>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Shopping List -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Shopping List</CardTitle>
                </CardHeader>
                <CardContent v-if="recipe.shopping_list" class="space-y-4">
                    <div
                        v-for="(items, section) in recipe.shopping_list"
                        :key="section"
                    >
                        <template v-if="items && items.length > 0">
                            <h3 class="text-sm font-semibold text-muted-foreground uppercase tracking-wide mb-1">
                                {{ sectionLabels[section] || section }}
                            </h3>
                            <ul class="space-y-0.5">
                                <li
                                    v-for="(item, i) in items"
                                    :key="i"
                                    class="text-sm"
                                >
                                    <span class="font-medium">{{ item.quantity }}</span>
                                    {{ item.item }}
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
                <CardHeader>
                    <CardTitle class="text-base">Mise En Place</CardTitle>
                </CardHeader>
                <CardContent v-if="recipe.mise_en_place && recipe.mise_en_place.length > 0" class="space-y-5">
                    <div
                        v-for="group in recipe.mise_en_place"
                        :key="group.step"
                        class="border-l-2 border-primary/20 pl-3"
                    >
                        <h3 class="text-sm font-semibold mb-1">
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
                                class="text-sm"
                            >
                                <span class="font-medium">{{ item.quantity }}</span>
                                {{ item.ingredient }}
                                <span v-if="item.prep" class="text-muted-foreground">({{ item.prep }})</span>
                            </li>
                        </ul>
                        <!-- Divider if both dry and wet -->
                        <div
                            v-if="group.dry?.length > 0 && group.wet?.length > 0"
                            class="border-t border-dashed border-border my-1"
                        />
                        <!-- Wet ingredients -->
                        <ul v-if="group.wet && group.wet.length > 0" class="space-y-0.5">
                            <li
                                v-for="(item, i) in group.wet"
                                :key="'wet-' + i"
                                class="text-sm"
                            >
                                <span class="font-medium">{{ item.quantity }}</span>
                                {{ item.ingredient }}
                                <span v-if="item.prep" class="text-muted-foreground">({{ item.prep }})</span>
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
                <CardHeader>
                    <CardTitle class="text-base">Cooking Steps</CardTitle>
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
    </AppLayout>
</template>
