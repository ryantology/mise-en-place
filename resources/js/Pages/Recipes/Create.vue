<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const page = usePage();

const form = useForm({
    url: '',
});

const flashError = computed(() => page.props.flash?.error);

const steps = [
    { key: 'scraping', label: 'Scraping recipe page' },
    { key: 'parsing', label: 'Parsing with AI' },
    { key: 'saving', label: 'Saving recipe' },
];

function submit() {
    form.post('/recipes');
}
</script>

<template>
    <AppLayout>
        <Head title="Add Recipe" />

        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
            <div class="max-w-xl mx-auto">
                <Card>
                    <CardHeader>
                        <CardTitle>Add a Recipe</CardTitle>
                        <CardDescription>
                            Paste a recipe URL and we'll format it for your thermal printer.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form @submit.prevent="submit" class="space-y-4">
                            <div class="space-y-2">
                                <Label for="url">Recipe URL</Label>
                                <Input
                                    id="url"
                                    v-model="form.url"
                                    type="url"
                                    placeholder="https://www.seriouseats.com/..."
                                    :disabled="form.processing"
                                    :class="{ 'border-destructive': form.errors.url }"
                                />
                                <p v-if="form.errors.url" class="text-sm text-destructive">
                                    {{ form.errors.url }}
                                </p>
                            </div>

                            <!-- Flash error from server -->
                            <div v-if="flashError" class="rounded-md border border-destructive/50 bg-destructive/10 p-3">
                                <p class="text-sm text-destructive">{{ flashError }}</p>
                            </div>

                            <Button type="submit" :disabled="form.processing" class="w-full">
                                <template v-if="form.processing">
                                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                    </svg>
                                    Parsing Recipe...
                                </template>
                                <template v-else>
                                    Parse Recipe
                                </template>
                            </Button>
                        </form>

                        <!-- Processing steps indicator -->
                        <div v-if="form.processing" class="mt-6 space-y-3">
                            <p class="text-sm text-muted-foreground">This may take 10-15 seconds while we scrape and parse the recipe.</p>
                            <div class="space-y-2">
                                <div
                                    v-for="step in steps"
                                    :key="step.key"
                                    class="flex items-center gap-2 text-sm text-muted-foreground"
                                >
                                    <svg class="animate-spin h-3 w-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                    </svg>
                                    {{ step.label }}
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
