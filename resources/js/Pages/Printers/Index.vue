<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    printers: { type: Array, required: true },
});
</script>

<template>
    <AppLayout>
        <Head title="Printers" />
        <h1 class="text-2xl font-bold">Printers</h1>
    </AppLayout>
</template>
