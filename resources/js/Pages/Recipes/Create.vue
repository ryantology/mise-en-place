<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const form = useForm({
    url: '',
});

function submit() {
    form.post('/recipes');
}
</script>

<template>
    <AppLayout>
        <Head title="Add Recipe" />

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
                                :class="{ 'border-destructive': form.errors.url }"
                            />
                            <p v-if="form.errors.url" class="text-sm text-destructive">
                                {{ form.errors.url }}
                            </p>
                        </div>
                        <Button type="submit" :disabled="form.processing" class="w-full">
                            {{ form.processing ? 'Parsing...' : 'Parse Recipe' }}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
