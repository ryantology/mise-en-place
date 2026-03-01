<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
</script>

<template>
    <AppLayout>
        <Head title="Home" />
        <div class="flex flex-col items-center justify-center py-20">
            <h1 class="text-4xl font-bold text-foreground">Mise En Place</h1>
            <p class="mt-3 text-lg text-muted-foreground">
                Recipe formatting for thermal printers
            </p>
            <div class="mt-8 flex gap-3">
                <Button as-child>
                    <Link href="/recipes/create">Add a Recipe</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link href="/recipes">View Recipes</Link>
                </Button>
            </div>
        </div>
    </AppLayout>
</template>
